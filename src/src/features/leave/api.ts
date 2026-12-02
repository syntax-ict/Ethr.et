import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiClient } from "@/api/client";
import { fetchAllPages } from "@/api/fetch-all-pages";
import type { components } from "@/api/generated";
import type { PaginatedResponse } from "@/api/types";

export type LeaveType = components["schemas"]["LeaveTypeResource"];
export type AccrualType = components["schemas"]["AccrualType"];
export type LeaveTypePayload = components["schemas"]["StoreLeaveTypeRequest"];
export type LeaveTypeUpdate = components["schemas"]["UpdateLeaveTypeRequest"];

/**
 * Where a person stands in the twelve months of Art. 85 sick leave: six
 * months within twelve, counted from the first sick day. Sent for a leave
 * type that follows Art. 85 instead of a meaningful remainder, which the
 * 30-day entitlement drove below zero after a long illness (K-50).
 */
export interface SickLeaveStanding {
  days_taken: number;
  days_allowed: number;
  period_start: string | null;
  period_end: string | null;
  next_tier: "full" | "half" | "unpaid" | "beyond";
  /** What a month is for this period, in days (LVR-SICK-07). Absent from an older response. */
  month_days?: number;
}

export interface LeaveBalance {
  leave_type: { name: string; code: string; public_id: string } | string;
  entitled_days: number;
  used_days: number;
  /** Days carried from the year before. */
  carried_days?: number;
  /** Days imported above the month's accrual target; the person sees them as carried days. */
  imported_excess_days?: number;
  remaining_days: number;
  sick_leave?: SickLeaveStanding;
}

export interface LeaveRequest {
  public_id: string;
  /**
   * Who asked. `/leave/team` loads it (LeaveRequestResource nests an
   * EmployeeResource); `/leave/my` does not, since that list is the caller's
   * own. The team list and calendar used to read an `employee_name` the API
   * never sent, so every row said "—" and every calendar badge "?".
   */
  employee?: { public_id: string; name: string } | null;
  leave_type: { name: string; code: string; public_id: string } | string;
  start_date: string;
  end_date: string;
  days: number;
  reason: string | null;
  status: string;
  /** `probation_sick` when the days are unpaid sick days in probation (LVR-SICK-11). */
  statutory_tag?: string | null;
  /** True when the person is on probation with no probation date, so the setting cannot apply to them. */
  probation_unknown?: boolean;
  created_at: string;
}

export function useLeaveBalance() {
  return useQuery<LeaveBalance[]>({
    queryKey: ["leave", "balance"],
    queryFn: async () => {
      const { data } = await apiClient.get("/leave/balance");
      return data;
    },
    staleTime: 5 * 60 * 1000,
  });
}

export function useMyLeaveRequests(params?: { page?: number }) {
  return useQuery<PaginatedResponse<LeaveRequest>>({
    queryKey: ["leave", "my", params],
    queryFn: async () => {
      const { data } = await apiClient.get("/leave/my", { params });
      return data;
    },
    staleTime: 2 * 60 * 1000,
  });
}

/**
 * Every approved request of the caller's, not the first page: the leave
 * charts spread them over the months they cover (charts upgrade,
 * 2026-11-04).
 */
export function useMyApprovedLeave() {
  return useQuery<LeaveRequest[]>({
    queryKey: ["leave", "my", "approved", "all"],
    queryFn: () =>
      fetchAllPages<LeaveRequest>("/leave/my", {
        "filter[status]": "approved",
      }),
    staleTime: 5 * 60 * 1000,
  });
}

export function useTeamLeaveRequests(params?: { page?: number }) {
  return useQuery<PaginatedResponse<LeaveRequest>>({
    queryKey: ["leave", "team", params],
    queryFn: async () => {
      const { data } = await apiClient.get("/leave/team", { params });
      return data;
    },
    staleTime: 2 * 60 * 1000,
  });
}

/**
 * The leave types an employee may request: active ones only, every page.
 * The request form used `useLeaveTypes`, which read the first 25 types and
 * included deactivated ones the API now refuses.
 */
export function useRequestableLeaveTypes() {
  return useQuery<LeaveType[]>({
    queryKey: ["leave-types", "requestable"],
    queryFn: () =>
      fetchAllPages<LeaveType>("/leave-types", { "filter[is_active]": 1 }),
    staleTime: 30 * 60 * 1000,
  });
}

/** Every leave type, active or not, for the management page. */
export function useAllLeaveTypes() {
  return useQuery<LeaveType[]>({
    queryKey: ["leave-types", "all"],
    queryFn: () => fetchAllPages<LeaveType>("/leave-types"),
  });
}

function useLeaveTypeMutation<TVars, TData>(
  mutationFn: (vars: TVars) => Promise<TData>,
) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["leave-types"] });
    },
  });
}

export function useCreateLeaveType() {
  return useLeaveTypeMutation(
    async (payload: LeaveTypePayload): Promise<LeaveType> =>
      (await apiClient.post("/leave-types", payload)).data,
  );
}

export function useUpdateLeaveType() {
  return useLeaveTypeMutation(
    async (vars: {
      publicId: string;
      payload: LeaveTypeUpdate;
    }): Promise<LeaveType> =>
      (await apiClient.put(`/leave-types/${vars.publicId}`, vars.payload)).data,
  );
}

/** An inactive copy with its own code. Body `{}`: the host refuses a bare POST. */
export function useDuplicateLeaveType() {
  return useLeaveTypeMutation(
    async (publicId: string): Promise<LeaveType> =>
      (await apiClient.post(`/leave-types/${publicId}/duplicate`, {})).data,
  );
}

export function useDeleteLeaveType() {
  return useLeaveTypeMutation(async (publicId: string): Promise<void> => {
    await apiClient.delete(`/leave-types/${publicId}`);
  });
}

export function useSubmitLeave() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: {
      leave_type_public_id: string;
      start_date: string;
      end_date: string;
      reason?: string;
    }) => {
      const { data } = await apiClient.post("/leave/request", payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["leave"] });
    },
  });
}

export function useApproveLeave() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.put(`/leave/${publicId}/approve`);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["leave"] });
      // The dashboard's Approvals badge counts pending requests.
      queryClient.invalidateQueries({ queryKey: ["dashboard"] });
    },
  });
}

export function useRejectLeave() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      reason,
    }: {
      publicId: string;
      reason: string;
    }) => {
      const { data } = await apiClient.put(`/leave/${publicId}/reject`, {
        reason,
      });
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["leave"] });
      queryClient.invalidateQueries({ queryKey: ["dashboard"] });
    },
  });
}

/**
 * HR cancelling approved leave (`endDate` null) or ending it early. The days
 * go back to the balance and the employee is notified.
 */
export function useRecallLeave() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      endDate,
      reason,
    }: {
      publicId: string;
      endDate: string | null;
      reason: string;
    }) => {
      const { data } = await apiClient.put(`/leave/${publicId}/recall`, {
        end_date: endDate,
        reason,
      });
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["leave"] });
      queryClient.invalidateQueries({ queryKey: ["dashboard"] });
    },
  });
}

export function useCancelLeave() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.put(`/leave/${publicId}/cancel`);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["leave"] });
    },
  });
}

// Derive display-safe leave type name from either object or string
export function leaveTypeName(leaveType: LeaveRequest["leave_type"]): string {
  if (typeof leaveType === "string") return leaveType;
  return leaveType?.name ?? "Leave";
}
