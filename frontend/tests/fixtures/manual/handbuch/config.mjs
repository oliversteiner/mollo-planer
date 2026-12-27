// A second app with its own manual: a workshop for pots. Two areas, one chapter, one right, one tool (Auftrag 157).
export default {
  areas: ['wheel', 'kiln'],
  texts: {
    en: { title: 'Pottery manual for agents', intro: 'What the workshop can do.' },
    de: { title: 'Töpferei: Handbuch für Agenten', intro: 'Was die Werkstatt kann.' }
  },
  inventory: {
    pages: ['frontend/app/pages'],
    rights: ['backend/PotRight.php'],
    commands: { folders: ['frontend/app'], files: ['pot-commands.ts'] },
    tools: ['backend/tools.json']
  }
}
