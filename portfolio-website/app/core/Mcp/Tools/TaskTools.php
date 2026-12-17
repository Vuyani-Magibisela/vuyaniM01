<?php
namespace App\Core\Mcp\Tools;

use App\Core\Mcp\Tool;
use App\Core\Mcp\ToolError;
use App\Models\Worklog;

require_once dirname(__DIR__, 3) . '/models/Worklog.php';

/** workLOG tasks, weeks, areas and logged time. View rules match public/js/worklog.js. */
final class TaskTools {
    private const PRIORITY = ['high' => 0, 'medium' => 1, 'low' => 2];

    /** @return Tool[] */
    public function tools(): array {
        return [
            new Tool('list_tasks', 'List workLOG tasks',
                'Lists tasks, highest priority first. Views: today (unfinished tasks planned for today or earlier, deadlines that are today or past, and waiting tasks whose follow-up date has arrived), '
                . 'week (every task in the current week, including done), inbox (unfinished tasks without a week), overdue (deadline has passed), waiting, and open (everything unfinished). '
                . 'Long descriptions are shortened; use get_task for the full text.',
                ['view' => ['type' => 'string', 'enum' => ['today', 'week', 'inbox', 'overdue', 'waiting', 'open'], 'default' => 'today'],
                    'area' => ['type' => 'string', 'description' => 'Only this area, ignoring case.'],
                    'search' => ['type' => 'string', 'description' => 'Text to find in the description, area or waiting-on person.'],
                    'limit' => Tool::LIMIT],
                [], $this->tasks(...)),
            new Tool('get_task', 'Read a workLOG task', 'Returns one task in full, including its time entries and version.',
                ['id' => ['type' => 'string', 'description' => 'Task ID from list_tasks.']], ['id'], $this->task(...)),
            new Tool('list_areas', 'List workLOG areas', 'Lists the areas tasks are grouped under, with the number of tasks in each.', [], [],
                fn() => ['areas' => (new Worklog())->areas()]),
            new Tool('list_weeks', 'List workLOG weeks', 'Lists weekly pages, newest first, with their review notes and task counts.', ['limit' => Tool::LIMIT], [], $this->weeks(...)),
            new Tool('time_summary', 'Summarise logged time',
                'Totals logged time per area and shows the ten tasks that took the most. Ranges: week (this week from Monday), 7d (last seven days), month (this month) or all. A timer that is still running is not counted.',
                ['range' => ['type' => 'string', 'enum' => ['week', '7d', 'month', 'all'], 'default' => 'week']], [], $this->time(...)),
        ];
    }

    private static function now(): \DateTimeImmutable {
        return new \DateTimeImmutable('now', new \DateTimeZone('Africa/Johannesburg'));
    }

    /** Returns [tasks, weeks by ID], without deleted records. */
    private function records(): array {
        $tasks = $weeks = [];
        foreach ((new Worklog())->snapshot()['records'] as $record) {
            if ($record['deleted']) continue;
            if ($record['kind'] === 'week') $weeks[$record['id']] = $record;
            else $tasks[] = $record;
        }
        return [$tasks, $weeks];
    }

    private static function minutes(array $task, ?string $from = null, ?string $to = null): int {
        $sum = 0;
        foreach ($task['data']['time_log'] ?? [] as $entry) {
            if ((!$from || $entry['on'] >= $from) && (!$to || $entry['on'] <= $to)) $sum += $entry['minutes'];
        }
        return $sum;
    }

    private static function shape(array $task, array $weeks): array {
        $data = $task['data'];
        return ['id' => $task['id'], 'version' => $task['version'], 'description' => $data['description'], 'status' => $data['status'],
            'priority' => $data['priority'], 'area' => $data['area'], 'week' => $weeks[$data['week_id'] ?? '']['data']['title'] ?? null,
            'planned_on' => $data['planned_on'], 'due_on' => $data['due_on'], 'waiting_on' => $data['waiting_on'], 'follow_up_on' => $data['follow_up_on'],
            'schedule' => $data['schedule'], 'finished_on' => $data['finished_on'], 'minutes_logged' => self::minutes($task),
            'timer_running' => ($data['timer_started_at'] ?? null) !== null];
    }

    private function tasks(array $arguments): array {
        [$tasks, $weeks] = $this->records();
        $today = self::now()->format('Y-m-d');
        $current = null;
        foreach ($weeks as $week) if ($week['data']['starts_on'] <= $today && $week['data']['ends_on'] >= $today) $current = $week['id'];
        $due = fn(?string $date) => $date !== null && $date <= $today;
        $tasks = array_filter($tasks, function (array $task) use ($arguments, $today, $current, $due): bool {
            $data = $task['data'];
            $open = $data['status'] !== 'done';
            $shown = match ($arguments['view']) {
                'today' => $open && ($due($data['planned_on']) || $due($data['due_on']) || ($data['status'] === 'waiting' && $due($data['follow_up_on']))),
                'week' => $current !== null && $data['week_id'] === $current,
                'inbox' => $open && !$data['week_id'],
                'overdue' => $open && $data['due_on'] !== null && $data['due_on'] < $today,
                'waiting' => $data['status'] === 'waiting',
                'open' => $open,
            };
            $area = $arguments['area'];
            $search = trim((string) $arguments['search']);
            return $shown && ($area === null || mb_strtolower(trim($data['area'])) === mb_strtolower(trim($area)))
                && ($search === '' || mb_stripos("{$data['description']}\n{$data['area']}\n{$data['waiting_on']}", $search) !== false);
        });
        $rank = fn(array $task) => [$task['data']['status'] === 'done', self::PRIORITY[$task['data']['priority']], $task['data']['position'], $task['data']['description']];
        usort($tasks, fn($a, $b) => $rank($a) <=> $rank($b));
        $page = array_map(function (array $task) use ($weeks): array {
            $row = self::shape($task, $weeks);
            $row['description'] = mb_strimwidth($row['description'], 0, 300, '…');
            return $row;
        }, array_slice($tasks, 0, $arguments['limit']));
        return ['today' => $today, 'view' => $arguments['view'], 'total' => count($tasks), 'tasks' => $page];
    }

    private function task(array $arguments): array {
        [$tasks, $weeks] = $this->records();
        foreach ($tasks as $task) {
            if ($task['id'] !== $arguments['id']) continue;
            return ['task' => self::shape($task, $weeks) + ['started_on' => $task['data']['started_on'],
                'time_log' => array_map(fn($entry) => ['on' => $entry['on'], 'minutes' => $entry['minutes'], 'note' => $entry['note']], $task['data']['time_log'] ?? []),
                'updated_at_utc' => $task['updated_at']]];
        }
        throw new ToolError('No task has this ID. Use list_tasks to find it.');
    }

    private function weeks(array $arguments): array {
        [$tasks, $weeks] = $this->records();
        usort($weeks, fn($a, $b) => $b['data']['starts_on'] <=> $a['data']['starts_on']);
        return ['total' => count($weeks), 'weeks' => array_map(function (array $week) use ($tasks): array {
            $own = array_filter($tasks, fn($task) => $task['data']['week_id'] === $week['id']);
            return ['id' => $week['id'], 'title' => $week['data']['title'], 'starts_on' => $week['data']['starts_on'], 'ends_on' => $week['data']['ends_on'],
                'review' => $week['data']['review'], 'tasks' => count($own), 'done' => count(array_filter($own, fn($task) => $task['data']['status'] === 'done'))];
        }, array_slice($weeks, 0, $arguments['limit']))];
    }

    private function time(array $arguments): array {
        $now = self::now();
        $to = $now->format('Y-m-d');
        $from = match ($arguments['range']) {
            'week' => $now->modify('monday this week')->format('Y-m-d'),
            '7d' => $now->modify('-6 days')->format('Y-m-d'),
            'month' => $now->format('Y-m-01'),
            'all' => $to = null,
        };
        $areas = $top = [];
        foreach ($this->records()[0] as $task) {
            if (!$minutes = self::minutes($task, $from, $to)) continue;
            $name = trim($task['data']['area']) ?: 'No area';
            $areas[mb_strtolower($name)] ??= ['area' => $name, 'minutes' => 0, 'tasks' => 0];
            $areas[mb_strtolower($name)]['minutes'] += $minutes;
            $areas[mb_strtolower($name)]['tasks']++;
            $top[] = ['id' => $task['id'], 'description' => mb_strimwidth($task['data']['description'], 0, 200, '…'), 'area' => $name, 'minutes' => $minutes];
        }
        usort($areas, fn($a, $b) => $b['minutes'] <=> $a['minutes']);
        usort($top, fn($a, $b) => $b['minutes'] <=> $a['minutes']);
        return ['range' => $arguments['range'], 'from' => $from, 'to' => $to, 'total_minutes' => array_sum(array_column($areas, 'minutes')),
            'areas' => $areas, 'tasks' => array_slice($top, 0, 10)];
    }
}
