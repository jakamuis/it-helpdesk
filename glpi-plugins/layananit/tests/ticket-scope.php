<?php

// Standalone fixture for the dashboard and its native search contract.
require_once __DIR__ . '/../inc/view.class.php';

const READ = 1;

class CommonITILActor
{
    public const ASSIGN = 2;
}

class Session
{
    public static function getLoginUserID(): int { return 42; }
}

class Plugin
{
    public static function getWebDir($name): string { return '/plugins/' . $name; }
}

class DefaultFilter
{
    public static function getSearchCriteria($itemtype): ?array { return null; }
}

class Dropdown
{
    public static function getDropdownName($table, $id): string
    {
        check($table === 'glpi_groups', 'Only resolve actual groups here');
        return [10 => 'Jaringan & Infrastruktur', 20 => 'Operasional L2'][$id] ?? '';
    }
}

class Ticket
{
    public const INCIDENT_TYPE = 1;
    public array $fields;

    public static function canView(): bool { return true; }
    public static function getStatus($status): string { return (string) $status; }
    public static function getPriorityName($priority): string { return (string) $priority; }

    public function can($id, $right): bool
    {
        $this->fields = Search::$tickets[$id];
        return $this->fields['visible'];
    }

    public function getGroups($role): array
    {
        return array_map(static fn($id) => ['groups_id' => $id], $this->fields['groups'][$role] ?? []);
    }

    public function getUsers($role): array
    {
        return array_map(static fn($id) => ['users_id' => $id], $this->fields['users'][$role] ?? []);
    }
}

class Search
{
    public static array $tickets = [];

    public static function getDatas($itemtype, $params, $columns = []): array
    {
        $rows = [];
        foreach (self::$tickets as $id => $ticket) {
            if ($ticket['visible'] && !$ticket['is_deleted'] && self::matches($params['criteria'], $ticket)) {
                $rows[$id] = ['id' => $id];
            }
        }
        krsort($rows);
        return ['data' => [
            'totalcount' => count($rows),
            'rows' => array_slice(array_values($rows), $params['start'] ?? 0, $params['list_limit']),
        ]];
    }

    private static function matches(array $criteria, array $ticket): bool
    {
        $result = true;
        foreach ($criteria as $criterion) {
            if (isset($criterion['criteria'])) {
                $match = self::matches($criterion['criteria'], $ticket);
            } else {
                $values = match ((int) $criterion['field']) {
                    2 => [$ticket['id']],
                    5 => $ticket['users'][CommonITILActor::ASSIGN] ?? [],
                    8 => $ticket['groups'][CommonITILActor::ASSIGN] ?? [],
                    12 => [$ticket['status']],
                    14 => [$ticket['type']],
                };
                check($criterion['searchtype'] === 'equals', 'Native equals operator');
                $match = in_array((int) $criterion['value'], $values, true);
            }
            $result = $criterion['link'] === 'OR' ? ($result || $match) : ($result && $match);
        }
        return $result;
    }
}

function getUserName(int $id): string { return [42 => 'Ayu', 43 => 'Dian'][$id] ?? ''; }

function htmlescape(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

function check(bool $condition, string $description): void
{
    if (!$condition) { throw new RuntimeException($description); }
}

function addTicket(int $id, array $fields = []): void
{
    Search::$tickets[$id] = $fields + [
        'id' => $id, 'type' => 1, 'status' => 1, 'visible' => true, 'is_deleted' => false,
        'name' => 'Incident ' . $id, 'content' => '', 'priority' => 3, 'groups' => [], 'users' => [],
    ];
}

addTicket(99, ['status' => 2, 'users' => [2 => [42]]]); // Direct, no group.
addTicket(98, ['status' => 4, 'groups' => [2 => [10]]]); // Team without PIC.
addTicket(97, ['status' => 3, 'groups' => [2 => [10, 20]], 'users' => [2 => [42, 43]]]);
addTicket(96, ['groups' => [2 => [20]]]);
addTicket(95, ['groups' => [1 => [10], 3 => [20]], 'users' => [1 => [42], 3 => [42]]]);
addTicket(94, ['status' => 5, 'groups' => [2 => [10]], 'users' => [2 => [42]]]);
addTicket(93, ['status' => 6]);
addTicket(92, ['visible' => false, 'groups' => [2 => [10]], 'users' => [2 => [42]]]);
addTicket(91, ['type' => 2, 'groups' => [2 => [10]], 'users' => [2 => [42]]]);
addTicket(90, ['is_deleted' => true, 'groups' => [2 => [10]], 'users' => [2 => [42]]]);
for ($id = 1; $id <= 9; $id++) { addTicket($id); }

function renderScope(string $scope): string
{
    $active = PluginLayananitTicketScope::search($scope, PluginLayananitTicketScope::ACTIVE, 8);
    ob_start();
    PluginLayananitView::ticketSummary($scope, $active);
    PluginLayananitView::incidentQueue($scope, $active['rows'] ?? []);
    return ob_get_clean();
}

function counter(string $html, string $key): int
{
    check(preg_match('/data-ticket-count="' . $key . '">(\d+)</', $html, $matches) === 1, 'Missing counter: ' . $key);
    return (int) $matches[1];
}

check(PluginLayananitTicketScope::selected(null) === 'all', 'Default scope');
check(PluginLayananitTicketScope::selected(['team']) === 'all', 'Invalid scope');
foreach ([
    [[], ['all' => 14, 'team' => 0, 'mine' => 2]],
    [[10, 20], ['all' => 14, 'team' => 3, 'mine' => 2]],
    [[30], ['all' => 14, 'team' => 0, 'mine' => 2]],
] as [$groups, $counts]) {
    $_SESSION['glpigroups'] = $groups;
    foreach ($counts as $scope => $expected) {
        $html = renderScope($scope);
        foreach ($counts as $key => $count) {
            check(counter($html, $key) === $count, 'Each tab keeps all three counts');
        }
        check(counter($html, 'status-0') === $expected, 'Active card matches selected tab');
        check(counter($html, 'status-4') === match ($scope) {
            'all' => 2, 'mine' => 1, 'team' => $groups === [10, 20] ? 1 : 0,
        }, 'Done card follows selected tab');
        check(preg_match('/href="([^"]+)">Lihat semua/', $html, $link) === 1, 'Full list link exists');
        parse_str(parse_url(html_entity_decode($link[1]), PHP_URL_QUERY), $query);
        $full = Search::getDatas('Ticket', $query + ['list_limit' => 100])['data']['rows'];
        check(count(array_unique(array_column($full, 'id'))) === $expected, 'Badge matches unique IDs in the full list');
        foreach ([90, 91, 92, 93, 94] as $excluded) {
            check(!in_array($excluded, array_column($full, 'id'), true), 'Excluded from full list: ' . $excluded);
            check(!str_contains($html, 'id=' . $excluded . '"'), 'Excluded from preview: ' . $excluded);
        }
        if ($scope === 'all') {
            check(substr_count($html, 'ticket.form.php?id=') === 8, 'Preview is limited to 8 rows');
        }
        if ($scope === 'mine') {
            check(str_contains($html, 'id=99"'), 'Direct assignment is included without a group');
            check(str_contains($html, '<td>—</td><td>Ayu</td><td>—</td>'), 'Direct assignment shows actual PIC');
        }
        if ($scope === 'team') {
            if ($groups === [10, 20]) {
                check(str_contains($html, '<td>Jaringan &amp; Infrastruktur</td><td>—</td><td>—</td>'), 'Group-only ticket keeps PIC blank');
                check(str_contains($html, '<td>Jaringan &amp; Infrastruktur, Operasional L2</td><td>Ayu, Dian</td><td>—</td>'), 'Show actual assignments and do not infer level');
                check(!str_contains($html, 'id=95"'), 'Requester and observer roles do not match team');
            } else {
                check(str_contains($html, $groups ? 'Tidak ada tiket aktif untuk tim Anda' : 'Anda belum tergabung dalam tim'), 'Team empty state');
            }
        }
    }
}
echo "PASS dashboard scope fixture\n";
