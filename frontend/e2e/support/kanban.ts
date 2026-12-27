import { artisan } from './helpers'

/**
 * Made-up projects for the tests of the board (Auftrag 144). The large one has the numbers of the survey in
 * docs/ux-kanban.md §1: 43 milestones (26 released), 212 todos, 745 tasks; not released: 73 ideas, 14 planned, 132 open
 * in 45 todos, 14 in review in 8 todos, 172 done.
 */
const PHP = `
$at = fn (int $minutes) => now()->startOfDay()->subDays(400)->addMinutes($minutes)->toDateTimeString();
$admin = App\\Models\\User::where('email', 'admin@e2e.test')->first();
$other = App\\Models\\User::factory()->create(['name' => 'Mia Muster']);
$agent = App\\Models\\User::factory()->create(['name' => 'Bot Beispiel', 'is_agent' => true]);
$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->withMember($other)->withMember($agent)->create(['name' => $name, 'description' => null]);
$labels = [];
foreach ([['feature', 'Feature', 'Feature', 'green'], ['bug', 'Fehler', 'Bug', 'red'], ['planning', 'Planung', 'Planning', 'indigo'], ['design', 'Design', 'Design', 'pink']] as $i => [$key, $de, $en, $color]) {
  $labels[] = $project->labels()->create(['key' => $key, 'names' => ['de' => $de, 'en' => $en], 'color' => $color, 'position' => $i])->id;
}
$themes = ['Auswertungen', 'Kundenbereich', 'Datenübernahme', 'Druckansicht', 'Adressbuch', 'Suchmaske', 'Dateiablage', 'Startseite'];
$parts = ['Klärung', 'Grundlage', 'Bedienung: Adressbuch', 'Darstellung: Dateiablage', 'Schnittstelle: Suchmaske', 'Abschluss'];
$words = ['Suchmaske auf dem Handy prüfen', 'Tests für die Druckansicht ergänzen', 'Texte der Statistikseite auf Deutsch und Englisch gegenlesen', 'Ladezeit der Dateiablage messen und Bilder verkleinern', 'Kalender: Export als CSV und PDF, mit Kopfzeile und Datum', 'Startseite aufräumen'];
$released = []; $open = [];
for ($m = 0; $m < 43; $m++) {
  $isReleased = $m < 26;
  $version = $m === 42 ? null : intdiv($m, 10) + 1 .'.'. $m % 10;
  $milestone = DB::table('milestones')->insertGetId(['project_id' => $project->id, 'position' => $m, 'title' => $version ? $themes[$m % 8] : 'Backlog', 'release_version' => $version, 'release_status' => $version ? ($isReleased ? 'released' : 'planned') : null, 'status' => $isReleased ? 'done' : 'open', 'created_at' => $at(0), 'updated_at' => $at(0)]);
  for ($t = 0; $t < ($isReleased ? 5 : ($m < 40 ? 5 : 4)); $t++) {
    $todo = DB::table('todos')->insertGetId(['milestone_id' => $milestone, 'project_id' => $project->id, 'position' => $t, 'title' => $parts[$t], 'status' => $isReleased ? 'done' : 'open', 'created_at' => $at(0), 'updated_at' => $at(0)]);
    $isReleased ? $released[] = $todo : $open[] = $todo;
  }
}
$rows = []; $places = []; $inTodo = []; $n = 0;
$add = function (string $status, int $count, array $todos) use (&$rows, &$places, &$inTodo, &$n, $project, $words, $admin, $other, $agent, $at) {
  for ($i = 0; $i < $count; $i++) {
    $todo = $todos[$i % count($todos)];
    $n++;
    $rows[] = ['todo_id' => $todo, 'project_id' => $project->id, 'title' => $words[$i % 6].' '.$n, 'status' => $status, 'commit' => $status === 'done' ? 'none' : null, 'without_commit' => $status === 'done',
      'done_at' => $status === 'done' ? $at($n) : null, 'board_position' => $places[$status] = ($places[$status] ?? -1) + 1, 'position' => $inTodo[$todo] = ($inTodo[$todo] ?? -1) + 1,
      'assigned_user_id' => $status === 'review' ? $agent->id : ($status === 'done' ? [$agent->id, $other->id][$i % 2] : ($i % 20 === 3 ? $admin->id : null)), 'created_at' => $at(0), 'updated_at' => $at(0)];
  }
};
$add('done', 340, $released); $add('done', 172, $open); $add('idea', 73, array_slice($open, 10)); $add('planned', 14, array_slice($open, 30, 7));
$add('open', 132, array_slice($open, 0, 45)); $add('review', 14, array_slice($open, 0, 8));
foreach (array_chunk($rows, 40) as $chunk) { DB::table('tasks')->insert($chunk); }
$pivot = [];
foreach (DB::table('tasks')->where('project_id', $project->id)->orderBy('id')->pluck('id') as $i => $id) { if ($i % 5 < 4) { $pivot[] = ['task_id' => $id, 'label_id' => $labels[$i % 5]]; } }
foreach (array_chunk($pivot, 300) as $chunk) { DB::table('label_task')->insert($chunk); }
echo ' PROJECT:'.$project->id;
`

function run(name: string, php: string): string {
  const id = artisan('tinker', `--execute=$name = '${name}'; ${php}`).match(/PROJECT:(\d+)/)?.[1]

  if (!id) {
    throw new Error(`The project ${name} was not created.`)
  }

  return id
}

export function largeProject(name = 'Kundenportal'): string {
  return run(name, PHP)
}

/** One milestone, one todo and three tasks: the board has to stay as simple as it was. */
export function smallProject(name = 'Vereinsfest'): string {
  return run(name, `
$admin = App\\Models\\User::where('email', 'admin@e2e.test')->first();
$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(['name' => $name, 'description' => null]);
$milestone = App\\Models\\Milestone::factory()->for($project)->create(['title' => 'Vorbereitung']);
$todo = App\\Models\\Todo::factory()->for($milestone)->create(['title' => 'Programm']);
foreach (['Plakat drucken', 'Helfer anfragen', 'Musik buchen'] as $title) { App\\Models\\Task::factory()->for($todo)->create(['title' => $title, 'status' => 'open']); }
echo ' PROJECT:'.$project->id;`)
}

/** The titles or numbers of the database, for what the page must agree with. */
export function query(php: string): string[] {
  return (artisan('tinker', `--execute=echo 'ROWS:'.collect(${php})->implode('|');`).split('ROWS:')[1] ?? '').trim().split('|')
}

/** 60 todos with open tasks, 40 of them in the first one: past the limits of rows (50) and of cards in a row (30). */
export function wideProject(name = 'Archivumzug'): string {
  return run(name, `
$admin = App\\Models\\User::where('email', 'admin@e2e.test')->first();
$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(['name' => $name, 'description' => null]);
$milestone = App\\Models\\Milestone::factory()->for($project)->create(['title' => 'Umzug']);
$rows = []; $n = 0;
for ($t = 0; $t < 60; $t++) {
  $todo = DB::table('todos')->insertGetId(['milestone_id' => $milestone->id, 'project_id' => $project->id, 'position' => $t, 'title' => 'Regal '.($t + 1), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
  for ($i = 0; $i < ($t === 0 ? 40 : 1); $i++) {
    $rows[] = ['todo_id' => $todo, 'project_id' => $project->id, 'title' => 'Schachtel '.(++$n), 'status' => 'open', 'without_commit' => false, 'board_position' => $n, 'position' => $i, 'created_at' => now(), 'updated_at' => now()];
  }
}
foreach (array_chunk($rows, 40) as $chunk) { DB::table('tasks')->insert($chunk); }
echo ' PROJECT:'.$project->id;`)
}
