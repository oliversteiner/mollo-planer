/**
 * Due dates come from the API as "YYYY-MM-DD" (scalar Date, no time and
 * no time zone). They are compared and shown as calendar days.
 */

/** Today as "YYYY-MM-DD" in the local time zone. */
export function today(now: Date = new Date()): string {
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')

  return `${now.getFullYear()}-${month}-${day}`
}

/** Due before today (due today is not overdue). */
export function isOverdue(dueDate: string | null | undefined, now: Date = new Date()): boolean {
  return Boolean(dueDate) && (dueDate as string) < today(now)
}

/**
 * Calendar day in the given language, for example "24.12.2026" (de-CH),
 * or with the month written out: "24. Dezember 2026".
 */
export function formatDate(dueDate: string, language: string, monthName = false): string {
  const [year, month, day] = dueDate.split('-').map(Number) as [number, number, number]
  const options: Intl.DateTimeFormatOptions = monthName
    ? { day: 'numeric', month: 'long', year: 'numeric' }
    : { day: '2-digit', month: '2-digit', year: 'numeric' }

  return new Intl.DateTimeFormat(language, options).format(new Date(year, month - 1, day))
}

/** Whether the point in time `a` is the same as or later than `b` (both ISO 8601 with their zone, as the API gives them). */
export function isAtOrAfter(a: string, b: string): boolean {
  return Date.parse(a) >= Date.parse(b)
}

/**
 * Point in time (ISO 8601 with its zone from the API, for example 2026-11-18T02:13:49+00:00) with date and
 * time, in the local zone of the browser. A value without a zone would be read as local time: the API
 * always gives one (docs/fix-m5.md F8.1).
 */
export function formatDateTime(value: string, language: string): string {
  return new Intl.DateTimeFormat(language, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

/**
 * How long ago a point in time was, in the unit that fits ("vor 2 Std."); the full date goes into the title next to it.
 * Under a minute reads "now"; from a week on the unit is days (no month arithmetic: the title has the date).
 */
export function formatRelative(value: string, language: string, now: Date = new Date()): string {
  const seconds = Math.round((new Date(value).getTime() - now.getTime()) / 1000)
  const format = new Intl.RelativeTimeFormat(language, { numeric: 'auto', style: 'short' })
  const steps: [Intl.RelativeTimeFormatUnit, number][] = [['day', 86400], ['hour', 3600], ['minute', 60]]

  for (const [unit, size] of steps) {
    if (Math.abs(seconds) >= size) {
      return format.format(Math.trunc(seconds / size), unit)
    }
  }

  return format.format(0, 'second')
}
