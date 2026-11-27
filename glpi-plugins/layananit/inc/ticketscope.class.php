<?php

class PluginLayananitTicketScope
{
    public const LABELS = ['all' => 'Semua Tiket', 'team' => 'Tim Saya', 'mine' => 'Tiket Saya'];
    public const ACTIVE = [1, 2, 3, 4];

    public static function selected($scope): string
    {
        return is_string($scope) && isset(self::LABELS[$scope]) ? $scope : 'all';
    }

    public static function hasTeam(): bool
    {
        // GLPI loads effective memberships for the active entities, including inherited groups.
        return !empty($_SESSION['glpigroups']);
    }

    public static function criteria(string $scope, array $statuses): array
    {
        // GLPI Ticket search options: 14 type, 12 status, 8 assigned group, 5 technician.
        $criteria = [self::equals(14, Ticket::INCIDENT_TYPE)];
        $criteria[] = self::anyOf(12, $statuses);
        if ($scope === 'team') {
            // Ticket IDs are positive. Keep the full search empty for a user without groups.
            $criteria[] = self::hasTeam() ? self::anyOf(8, $_SESSION['glpigroups']) : self::equals(2, 0);
        } elseif ($scope === 'mine') {
            $criteria[] = self::equals(5, (int) Session::getLoginUserID());
        }
        return $criteria;
    }

    public static function search(string $scope, array $statuses, int $limit = 1): array
    {
        if ($scope === 'team' && !self::hasTeam()) {
            return [];
        }
        $criteria = self::criteria($scope, $statuses);
        // The full Incident list applies GLPI's configured default filter in manageParams().
        if ($defaultFilter = DefaultFilter::getSearchCriteria('Ticket')) {
            $criteria[] = $defaultFilter['search_criteria'];
        }
        // GLPI selects distinct ticket IDs and groups actor search options by ticket.
        $data = Search::getDatas('Ticket', [
            'criteria' => $criteria,
            'start' => 0,
            'list_limit' => $limit,
            'is_deleted' => 0,
            'sort' => 2,
            'order' => 'DESC',
        ], [2]);
        return $data['data'] ?? [];
    }

    private static function anyOf(int $field, array $values): array
    {
        $criteria = [];
        foreach ($values as $value) {
            $criteria[] = self::equals($field, (int) $value, $criteria ? 'OR' : 'AND');
        }
        return ['link' => 'AND', 'criteria' => $criteria];
    }

    private static function equals(int $field, int $value, string $link = 'AND'): array
    {
        return ['link' => $link, 'field' => $field, 'searchtype' => 'equals', 'value' => $value];
    }
}
