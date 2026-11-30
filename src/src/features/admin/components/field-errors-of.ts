/** A 422's field errors, first message per field; empty for any other error. */
export function fieldErrorsOf(err: unknown): Record<string, string> {
  const data = (
    err as { response?: { data?: { errors?: Record<string, string[]> } } }
  ).response?.data;
  const errors: Record<string, string> = {};
  for (const [field, messages] of Object.entries(data?.errors ?? {})) {
    if (messages[0]) errors[field] = messages[0];
  }
  return errors;
}
