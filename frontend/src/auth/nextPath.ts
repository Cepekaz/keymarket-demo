/**
 * Where to go after logging in, from "?next=/cart". Only paths inside this site
 * are accepted, so a crafted link like /login?next=https://evil.example cannot
 * send people to another website after they sign in (an "open redirect").
 */
export function safeNextPath(value: string | null | undefined, fallback = '/'): string {
  if (!value || !value.startsWith('/') || value.startsWith('//') || value.startsWith('/\\')) {
    return fallback;
  }
  // Going "back" to the login or register page after logging in makes no sense.
  if (/^\/(login|register)(?=[/?#]|$)/.test(value)) {
    return fallback;
  }
  return value;
}
