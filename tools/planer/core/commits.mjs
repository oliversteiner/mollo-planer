/**
 * Die Commits eines Tasks als Liste (Auftrag 48): das Feld commits, sonst das alte Feld commit als Text, «a, b» und
 * «a,b» aufgeteilt. Leere Einträge fallen weg.
 */
export function commitsOf(task) {
  if (Array.isArray(task.commits)) {
    return task.commits.filter((entry) => typeof entry === 'string' && entry.trim() !== '').map((entry) => entry.trim());
  }
  if (typeof task.commit === 'string') {
    return task.commit.split(/[\s,]+/).filter((entry) => entry !== '');
  }
  return [];
}
