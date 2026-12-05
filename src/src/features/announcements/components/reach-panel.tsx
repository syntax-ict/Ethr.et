"use client";

import { useState } from "react";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { PaginationControls } from "@/components/shared/pagination-controls";
import { SimpleTable } from "@/components/shared/simple-table";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useCurrentUser } from "@/features/auth/api";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import {
  useAnnouncementReaders,
  type Announcement,
  type ReaderState,
} from "../api";

/**
 * What a manager sees under a notice: how far it reached, and who is still
 * pending, who has read it and who has acknowledged it. Counted by the server
 * inside the current audience, so the read figure never exceeds the audience.
 */
export function ReachPanel({ announcement }: { announcement: Announcement }) {
  const { t } = useT();
  const reach = announcement.reach;
  const asks = announcement.requires_acknowledgement;
  const [state, setState] = useState<ReaderState>("pending");
  const [page, setPage] = useState(1);

  if (!reach) return null;

  const line = asks
    ? t(
        "announcements.reach_line_ack",
        "Read by :read of :audience · Acknowledged :acknowledged",
        {
          read: reach.read,
          audience: reach.audience,
          acknowledged: reach.acknowledged,
        },
      )
    : t("announcements.reach_line", "Read by :read of :audience", {
        read: reach.read,
        audience: reach.audience,
      });

  return (
    <section
      aria-label={t("announcements.reach_title", "Who has read this")}
      className="mt-6 border-t border-border pt-4"
    >
      <p className="text-sm font-medium text-foreground">{line}</p>
      <Tabs
        value={state}
        onValueChange={(value) => {
          setState(value as ReaderState);
          setPage(1);
        }}
        className="mt-3"
      >
        <TabsList>
          <TabsTrigger value="pending">
            {t("announcements.readers_pending", "Pending")}
          </TabsTrigger>
          <TabsTrigger value="read">
            {t("announcements.readers_read", "Read")}
          </TabsTrigger>
          {asks && (
            <TabsTrigger value="acknowledged">
              {t("announcements.readers_acknowledged", "Acknowledged")}
            </TabsTrigger>
          )}
        </TabsList>
        {(
          [
            "pending",
            "read",
            ...(asks ? ["acknowledged"] : []),
          ] as ReaderState[]
        ).map((value) => (
          <TabsContent key={value} value={value}>
            <ReadersList
              publicId={announcement.public_id}
              state={value}
              page={page}
              onPageChange={setPage}
            />
          </TabsContent>
        ))}
      </Tabs>
    </section>
  );
}

function ReadersList({
  publicId,
  state,
  page,
  onPageChange,
}: {
  publicId: string;
  state: ReaderState;
  page: number;
  onPageChange: (page: number) => void;
}) {
  const { t } = useT();
  const { formatDateTime } = useDateFormatters();
  const query = useAnnouncementReaders(publicId, state, page);
  const { data: me } = useCurrentUser();

  /**
   * The server sends no name for an account with neither an employee record
   * nor a display name, rather than leak the login. Say so, and say "you" for
   * the signed-in person's own row.
   */
  function nameCell(person: { public_id: string; name: string | null }) {
    const isMe = !!me?.public_id && person.public_id === me.public_id;
    if (isMe) {
      return person.name
        ? t("announcements.readers_you_named", ":name (you)", {
            name: person.name,
          })
        : t("announcements.readers_you", "You");
    }
    if (person.name) return person.name;
    return (
      <span className="text-muted-foreground">
        {t("announcements.readers_no_name", "No name on record")}
      </span>
    );
  }

  return (
    <div className="mt-3">
      <QueryBoundary query={query} isEmpty={() => false}>
        {(result) => (
          <>
            <SimpleTable
              caption={t(
                "announcements.readers_caption",
                "People and what they did with this notice",
              )}
              headers={[
                t("announcements.readers_name", "Name"),
                t("announcements.readers_department", "Department"),
                t("announcements.readers_read_at", "Read"),
                t("announcements.readers_acknowledged_at", "Acknowledged"),
              ]}
              colClassName={["", "hidden sm:table-cell", "", ""]}
              rows={result.data.map((person) => ({
                key: person.public_id,
                cells: [
                  nameCell(person),
                  person.department ?? "",
                  person.read_at ? formatDateTime(person.read_at) : "",
                  person.acknowledged_at
                    ? formatDateTime(person.acknowledged_at)
                    : "",
                ],
              }))}
              empty={{
                title: t("announcements.readers_empty", "Nobody here"),
              }}
            />
            <PaginationControls
              meta={result.meta}
              onPageChange={onPageChange}
            />
          </>
        )}
      </QueryBoundary>
    </div>
  );
}
