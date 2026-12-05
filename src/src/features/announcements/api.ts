import { useEffect, useRef } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import axios from "axios";
import { apiClient, refreshSessionQuietly } from "@/api/client";
import type { components, operations } from "@/api/generated";
import type { PaginatedResponse } from "@/api/types";
import type { AnnouncementReactionValue } from "@/lib/options/announcement";
import { saveBlob } from "@/lib/utils/csv-export";

// Shapes come from the generated contract. The hand-written ones they replace
// had drifted: a `status` field the resource never returns (which emptied the
// dashboard card), `target` where the API reads `target_type`, and a priority
// union missing "low".
export type Announcement = components["schemas"]["AnnouncementResource"];
export type CreateAnnouncementPayload =
  components["schemas"]["StoreAnnouncementRequest"];
export type UpdateAnnouncementPayload =
  components["schemas"]["UpdateAnnouncementRequest"];
export type AnnouncementPriority = NonNullable<
  CreateAnnouncementPayload["priority"]
>;

export type AnnouncementReader =
  components["schemas"]["AnnouncementReaderResource"];
export type ReaderState = "pending" | "read" | "acknowledged";

/** The caller's own read and acknowledgement times, as the API answers them. */
export interface MyAnnouncementState {
  read_at: string | null;
  acknowledged_at: string | null;
}

const keys = {
  all: ["announcements"] as const,
  list: (params?: { page?: number }) =>
    ["announcements", "list", params] as const,
};

/**
 * Every announcement in any state (draft, scheduled, published, archived),
 * newest first: the publishing view, for whoever may manage announcements.
 * The API refuses it to anyone else.
 *
 * A page at a time, like the reading list. It fetched every page at once until
 * 2026-11-22, so an organisation with a long history rendered its whole
 * archive into the DOM on every visit (interface audit W-18).
 */
export function useManagedAnnouncements(enabled: boolean, page = 1) {
  return useQuery<PaginatedResponse<Announcement>>({
    queryKey: [...keys.all, "manage", page],
    queryFn: async () =>
      (await apiClient.get("/announcements", { params: { manage: 1, page } }))
        .data,
    enabled,
  });
}

/**
 * One page of live announcements, in the server's order. The reading list and
 * the dashboard widget both read it; the list pages through it rather than
 * fetching every page at once.
 */
export function useAnnouncements(params?: { page?: number }) {
  return useQuery<PaginatedResponse<Announcement>>({
    queryKey: keys.list(params),
    queryFn: async () =>
      (await apiClient.get("/announcements", { params })).data,
  });
}

/**
 * One announcement, for the reading pane.
 *
 * `GET /announcements/{id}` re-runs the same two scopes the list applies, so a
 * draft, a story scheduled for later, an expired one or one addressed to
 * another department answers 404 — the same body a missing id gets, which is
 * what stops a public id being confirmed across that line. A manager may read
 * every one, since they write and edit them.
 */
export function useAnnouncement(
  publicId: string | null,
  options: { quiet?: boolean; enabled?: boolean } = {},
) {
  const { quiet = false, enabled = true } = options;
  return useQuery<Announcement>({
    queryKey: [...keys.all, "one", publicId],
    queryFn: async () => {
      if (!quiet)
        return (await apiClient.get(`/announcements/${publicId}`)).data;

      // A public page that only offers more to a signed-in reader: a 401 is
      // "not signed in", never a reason to clear the session or leave the
      // page. One quiet renewal, one retry, then the failure is the answer.
      const read = () =>
        apiClient.get(`/announcements/${publicId}`, { skipAuthRefresh: true });
      try {
        return (await read()).data;
      } catch (error) {
        if (!axios.isAxiosError(error) || error.response?.status !== 401) {
          throw error;
        }
        if (!(await refreshSessionQuietly())) throw error;
        return (await read()).data;
      }
    },
    enabled: publicId !== null && enabled,
    // A story the reader may not see is a settled answer, not a hiccup.
    retry: false,
  });
}

/**
 * Tell the server this person opened the notice, once per opening. A failure
 * is ignored on purpose: the read is only a receipt, so a dropped connection
 * must not interrupt reading. It is sent again the next time the notice is
 * opened, because the guard is cleared when the pane closes or the send fails.
 */
export function useMarkAnnouncementRead(
  publicId: string | null,
  enabled: boolean,
) {
  const queryClient = useQueryClient();
  const sent = useRef<string | null>(null);

  useEffect(() => {
    if (publicId === null) {
      sent.current = null;
      return;
    }
    if (!enabled || sent.current === publicId) return;
    sent.current = publicId;
    apiClient
      .post<MyAnnouncementState>(`/announcements/${publicId}/read`)
      .then(() => queryClient.invalidateQueries({ queryKey: keys.all }))
      .catch(() => {
        sent.current = null;
      });
  }, [publicId, enabled, queryClient]);
}

/**
 * Acknowledge a notice. Not optimistic: it is a record, so the screen says
 * "acknowledged" only once the server has written it.
 */
export function useAcknowledgeAnnouncement() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (publicId: string): Promise<MyAnnouncementState> =>
      (await apiClient.post(`/announcements/${publicId}/acknowledge`)).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: keys.all });
    },
  });
}

type ReactionResponse =
  operations["announcement.react"]["responses"][200]["content"]["application/json"];
export type AnnouncementReactions = ReactionResponse["reactions"];

/**
 * Set, change or clear (null) the caller's reaction. Optimistic, as marking a
 * notification read is: it is a light answer, not a record anyone relies on,
 * so the pane shows it at once and puts it back, with the server's counts, if
 * the save fails.
 */
export function useReactToAnnouncement(publicId: string) {
  const queryClient = useQueryClient();
  const key = [...keys.all, "one", publicId];

  return useMutation({
    // One scope per notice: mutations sharing it run one after another, so two
    // quick taps cannot race and an earlier failure's rollback cannot wipe a
    // later optimistic state.
    scope: { id: `announcement-reaction-${publicId}` },
    mutationFn: async (
      reaction: AnnouncementReactionValue | null,
    ): Promise<ReactionResponse> =>
      (await apiClient.put(`/announcements/${publicId}/reaction`, { reaction }))
        .data,
    onMutate: async (reaction) => {
      await queryClient.cancelQueries({ queryKey: key });
      const before = queryClient.getQueryData<Announcement>(key);
      if (before?.reactions) {
        const counts = { ...before.reactions };
        const was = before.my_reaction as AnnouncementReactionValue | null;
        if (was && was in counts) counts[was] = Math.max(0, counts[was] - 1);
        if (reaction) counts[reaction] += 1;
        queryClient.setQueryData<Announcement>(key, {
          ...before,
          my_reaction: reaction,
          reactions: counts,
        });
      }
      return { before };
    },
    onError: (_error, _reaction, context) => {
      if (context?.before) queryClient.setQueryData(key, context.before);
    },
    onSuccess: (data) => {
      queryClient.setQueryData<Announcement>(key, (current) =>
        current
          ? {
              ...current,
              my_reaction: data.my_reaction,
              reactions: data.reactions,
            }
          : current,
      );
    },
  });
}

/** Who a notice reached, one state and one page at a time, for a manager. */
export function useAnnouncementReaders(
  publicId: string,
  state: ReaderState,
  page: number,
) {
  return useQuery<PaginatedResponse<AnnouncementReader>>({
    queryKey: [...keys.all, "readers", publicId, state, page],
    queryFn: async () =>
      (
        await apiClient.get(`/announcements/${publicId}/readers`, {
          params: { state, page, per_page: 25 },
        })
      ).data,
  });
}

function useAnnouncementMutation<TVars, TData>(
  mutationFn: (vars: TVars) => Promise<TData>,
) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: keys.all });
    },
  });
}

export function useCreateAnnouncement() {
  return useAnnouncementMutation(
    async (payload: CreateAnnouncementPayload): Promise<Announcement> =>
      (await apiClient.post("/announcements", payload)).data,
  );
}

export function useUpdateAnnouncement() {
  return useAnnouncementMutation(
    async (vars: {
      publicId: string;
      payload: UpdateAnnouncementPayload;
    }): Promise<Announcement> =>
      (await apiClient.put(`/announcements/${vars.publicId}`, vars.payload))
        .data,
  );
}

export function useDeleteAnnouncement() {
  return useAnnouncementMutation(async (publicId: string): Promise<void> => {
    await apiClient.delete(`/announcements/${publicId}`);
  });
}

/**
 * Give a story a cover photo, replacing any before it. The server re-encodes
 * it and serves it at an address that changes with every upload.
 */
export function useUploadAnnouncementCover() {
  return useAnnouncementMutation(
    async (vars: { publicId: string; file: File }): Promise<Announcement> => {
      const body = new FormData();
      body.append("image", vars.file);
      return (
        await apiClient.post(`/announcements/${vars.publicId}/cover`, body, {
          headers: { "Content-Type": "multipart/form-data" },
        })
      ).data;
    },
  );
}

export function useRemoveAnnouncementCover() {
  return useAnnouncementMutation(
    async (publicId: string): Promise<Announcement> =>
      (await apiClient.delete(`/announcements/${publicId}/cover`)).data,
  );
}

/** Attach a PDF to a story; the response lists every document it carries. */
export function useUploadAnnouncementFile() {
  return useAnnouncementMutation(
    async (vars: { publicId: string; file: File }): Promise<Announcement> => {
      const body = new FormData();
      body.append("file", vars.file);
      return (
        await apiClient.post(`/announcements/${vars.publicId}/files`, body, {
          headers: { "Content-Type": "multipart/form-data" },
        })
      ).data;
    },
  );
}

export function useRemoveAnnouncementFile() {
  return useAnnouncementMutation(
    async (vars: { publicId: string; fileId: string }): Promise<Announcement> =>
      (
        await apiClient.delete(
          `/announcements/${vars.publicId}/files/${vars.fileId}`,
        )
      ).data,
  );
}

/**
 * Download one of a story's documents in the app. Through the API client, as
 * receipts are: on the shared host the organisation travels in `X-Tenant`,
 * which a plain link cannot send.
 */
export async function downloadAnnouncementFile(
  publicId: string,
  file: { id: string; name: string },
): Promise<void> {
  const { data } = await apiClient.get<Blob>(
    `/announcements/${publicId}/files/${file.id}`,
    { responseType: "blob" },
  );
  saveBlob(file.name, data);
}
