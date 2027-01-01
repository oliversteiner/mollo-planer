/** What an adopted idea says about its implementation (Auftrag 110): the day, and the todos or else the free reference. */
export interface ImplementedIdea {
  status: string
  adoptedAt?: string | null
  implementedAt?: string | null
  implementedRef?: string | null
  todos: readonly unknown[]
}

/** The day to show (YYYY-MM-DD): the given one, otherwise the local day of the adoption. */
export function implementedDay(idea: ImplementedIdea): string | null {
  if (idea.implementedAt) {
    return idea.implementedAt
  }
  if (!idea.adoptedAt) {
    return null
  }

  const at = new Date(idea.adoptedAt)
  const two = (value: number) => String(value).padStart(2, '0')

  return `${at.getFullYear()}-${two(at.getMonth() + 1)}-${two(at.getDate())}`
}

/** Only an adopted idea of which it is known with what it was done. */
export function isImplemented(idea: ImplementedIdea): boolean {
  return idea.status === 'ADOPTED' && (idea.todos.length > 0 || Boolean(idea.implementedRef))
}

/** The address of a reference, only http and https; any other text stays text. */
export function referenceUrl(reference: string): string | null {
  if (!/^https?:\/\/\S+$/i.test(reference)) {
    return null
  }

  try {
    return new URL(reference).href
  } catch {
    return null
  }
}
