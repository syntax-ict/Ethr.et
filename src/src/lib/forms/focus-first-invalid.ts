/**
 * Move focus to the first of `ids` that names an enabled element on the page.
 *
 * A hand-rolled form that shows a server's field errors and returns leaves
 * focus on the Save button, so a keyboard or screen-reader user is not told
 * which field was refused. Pass the ids in the order the fields appear in the
 * form; an id with no element (a field the form does not show) is skipped.
 * A Radix `Select` is focused through its trigger's id.
 *
 * Call it from an effect that runs after the errors have rendered, so the
 * element exists and `aria-invalid` is already set. Returns whether anything
 * took focus.
 */
export function focusFirstInvalid(ids: readonly string[]): boolean {
  for (const id of ids) {
    const el = document.getElementById(id);
    if (el instanceof HTMLElement && !(el as HTMLInputElement).disabled) {
      el.focus();
      return true;
    }
  }
  return false;
}
