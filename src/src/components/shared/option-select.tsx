"use client";

import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useT } from "@/lib/i18n/useT";

/**
 * A pick list over one of the fixed lists in `lib/options` (gender, marital
 * status, relationship, education level), so every form offers the same
 * choices in the same words.
 *
 * Nothing already saved is lost to the list:
 *  - a stored value that is not on it is shown as it was written, as an extra
 *    entry, and stays the value until the person picks something else;
 *  - with `otherValue`, that entry is "Other" and a text box beside it keeps
 *    what the person types, which is how the emergency-contact relationship
 *    still takes "Uncle" or "Neighbour".
 */
export function OptionSelect({
  id,
  value,
  onChange,
  options,
  getLabel,
  placeholder,
  otherValue,
  otherLabel,
  disabled,
  className,
  "aria-invalid": ariaInvalid,
  "aria-describedby": ariaDescribedBy,
}: {
  id: string;
  value: string | null | undefined;
  onChange: (value: string) => void;
  options: readonly string[];
  getLabel: (value: string) => string;
  placeholder?: string;
  /** The list entry that opens a text box for a value the list does not have. */
  otherValue?: string;
  /** What the text box beside "Other" asks for; also its accessible name. */
  otherLabel?: string;
  disabled?: boolean;
  className?: string;
  "aria-invalid"?: true;
  "aria-describedby"?: string;
}) {
  const { t } = useT();
  const current = value ?? "";
  const known = options.includes(current);
  const typed = current !== "" && !known ? current : "";
  const offersOther = otherValue !== undefined;
  const showBox = offersOther && (typed !== "" || current === otherValue);
  const selected = offersOther && typed !== "" ? otherValue : current;
  const extra = !offersOther && typed !== "" ? typed : null;

  return (
    <div className="space-y-2">
      <Select value={selected} onValueChange={onChange} disabled={disabled}>
        <SelectTrigger
          id={id}
          className={className}
          aria-invalid={ariaInvalid}
          aria-describedby={ariaDescribedBy}
        >
          <SelectValue
            placeholder={placeholder ?? t("common.select", "Select")}
          />
        </SelectTrigger>
        <SelectContent>
          {options.map((option) => (
            <SelectItem key={option} value={option}>
              {getLabel(option)}
            </SelectItem>
          ))}
          {extra !== null && <SelectItem value={extra}>{extra}</SelectItem>}
        </SelectContent>
      </Select>
      {showBox && (
        <Input
          aria-label={otherLabel}
          placeholder={otherLabel}
          maxLength={100}
          value={typed}
          disabled={disabled}
          onChange={(event) => {
            onChange(
              event.target.value.trim() === ""
                ? (otherValue as string)
                : event.target.value,
            );
          }}
        />
      )}
    </div>
  );
}
