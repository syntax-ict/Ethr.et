"use client";

import { Checkbox } from "@/components/ui/checkbox";
import { useT } from "@/lib/i18n/useT";
import { columnLabel } from "@/features/employees/employee-columns";
import type { StagedChange, StagingRow } from "../types";

type Translate = ReturnType<typeof useT>["t"];

/**
 * What a list adds as a record of its own, for a person who has none. They
 * are not columns, so they have words of their own here.
 */
const RECORDS = ["bank", "emergency_contact", "contract"];

function fieldLabel(field: string, t: Translate): string {
  switch (field) {
    case "bank":
      return t("setup2.change_bank", "Bank account");
    case "emergency_contact":
      return t("setup2.change_emergency_contact", "Emergency contact");
    case "contract":
      return t("setup2.change_contract", "Contract");
    default:
      return columnLabel(field, t);
  }
}

/** One change in words. A masked field is named and its values are not. */
function describe(change: StagedChange, t: Translate): string {
  const field = fieldLabel(change.field, t);

  if (change.taken) {
    return t(
      "setup2.changes_taken",
      ":field: :value belongs to someone else and is left as it is",
      { field, value: change.incoming ?? "" },
    );
  }

  if (change.kind === "fill" && RECORDS.includes(change.field)) {
    return t("setup2.changes_adds", "Adds :field: :value", {
      field,
      value: change.incoming ?? "",
    });
  }

  if (change.kind === "fill") {
    return change.incoming === null
      ? t("setup2.changes_fills", "Fills in :field", { field })
      : t("setup2.changes_fill_value", "Fills in :field: :value", {
          field,
          value: change.incoming,
        });
  }

  if (change.incoming === null) {
    return t(
      "setup2.changes_conflict_masked",
      ":field is different in this list",
      { field },
    );
  }

  return change.current === null
    ? t("setup2.changes_conflict_incoming", ":field: this list has :incoming", {
        field,
        incoming: change.incoming,
      })
    : t(
        "setup2.changes_conflict",
        ":field: ETHR has :current, this list has :incoming",
        { field, current: change.current, incoming: change.incoming },
      );
}

/**
 * What adding a matched row would change on the employee it matched.
 *
 * A blank in ETHR is filled without asking. A difference is written only
 * where the reviewer ticks it, and ticking is offered only to someone who may
 * edit that employee. A difference in a person's job (and, in a list that
 * completes people, their pay) is locked: it is shown, said to be left as it
 * is, and offers no tick. One employee record per person: the row never becomes
 * a second one, so this is where its details go.
 */
export function StagedChanges({
  row,
  locked,
  onAccept,
}: {
  row: StagingRow;
  /** The row is written, or the list is no longer open for review. */
  locked: boolean;
  onAccept: (fields: string[]) => void;
}) {
  const { t } = useT();
  const changes = row.changes ?? [];

  // Once the row is written the list is history: "ETHR has" would no longer
  // be true of anything that was accepted.
  if (row.action !== "merge" || changes.length === 0 || row.processed_at) {
    return null;
  }

  const held = row.scheduled_action || !row.can_apply_changes;
  const accepted = changes
    .filter((change) => change.accepted)
    .map((change) => change.field);

  function toggle(field: string, on: boolean) {
    onAccept(
      on
        ? [...accepted.filter((f) => f !== field), field]
        : accepted.filter((f) => f !== field),
    );
  }

  return (
    <div className="space-y-1 border-t border-dashed pt-1">
      <p className="text-caption font-medium text-foreground">
        {t("setup2.changes_title", "Changes to their record")}
      </p>

      {held && (
        <p className="text-caption text-muted-foreground">
          {row.scheduled_action
            ? t(
                "setup2.changes_scheduled",
                "A change to this person is scheduled for a later date, so their record is left as it is.",
              )
            : t(
                "setup2.changes_not_permitted",
                "You cannot edit this person, so their record is left as it is.",
              )}
        </p>
      )}

      <ul className="space-y-1">
        {changes.map((change) => {
          const id = `${row.public_id}-${change.field}`;
          const choosable = change.kind === "conflict" && !change.taken;

          return (
            <li
              key={change.field}
              className="text-caption text-muted-foreground"
            >
              <span>{describe(change, t)}</span>
              {change.kind === "locked" && (
                <span className="ml-1 italic">
                  {t(
                    "setup2.changes_locked",
                    "Left as it is. Change it with a personnel action.",
                  )}
                </span>
              )}
              {choosable && (
                <span className="ml-2 inline-flex items-center gap-1 align-middle">
                  <Checkbox
                    id={id}
                    checked={change.accepted}
                    disabled={locked || held}
                    onCheckedChange={(value) =>
                      toggle(change.field, value === true)
                    }
                  />
                  <label htmlFor={id} className="text-foreground">
                    {t("setup2.changes_accept", "Use this list's value")}
                  </label>
                </span>
              )}
            </li>
          );
        })}
      </ul>
    </div>
  );
}
