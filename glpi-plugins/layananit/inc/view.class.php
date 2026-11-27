<?php
require_once __DIR__ . '/ticketfeed.class.php';
require_once __DIR__ . '/ticketscope.class.php';
class PluginLayananitView
{
    public static function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public static function root(): string { return rtrim((string) ($GLOBALS['CFG_GLPI']['root_doc'] ?? ''), '/'); }
    public static function native(string $path): string { return self::root() . $path; }
    public static function url(string $page = 'dashboard'): string { return Plugin::getWebDir('layananit') . '/front/index.php?page=' . rawurlencode($page); }
    public static function admin(): bool { return Session::haveRight('config', UPDATE); }
    public static function requestAvailable(): bool { return Plugin::isPluginActive('itrequest'); }
    public static function header(string $page): void
    {
        $h = [self::class, 'h'];
        $links = ['dashboard' => ['Dashboard Tiket','ti-home'], 'incident' => ['Incident','ti-ticket'],
            'request' => ['Request IT','ti-clipboard-check'], 'Computer' => ['Computer','ti-device-desktop'],
            'Monitor' => ['Monitor','ti-device-desktop'], 'Printer' => ['Printer','ti-printer'], 'users' => ['Manajemen User','ti-users'], 'report' => ['Reporting','ti-chart-bar'], 'more' => ['Fitur Lainnya','ti-apps']];
        echo '<link rel="stylesheet" href="' . $h(Plugin::getWebDir('layananit') . '/public/app.css?v=20261120') . '"><div class="lti"><aside class="lti-sidebar"><a class="lti-brand" href="' . $h(self::url()) . '"><img class="lti-logo" src="' . $h(Plugin::getWebDir('layananit') . '/public/samator-logo.png') . '" alt="Samator" width="190" height="34"><span>IT Helpdesk</span></a><nav aria-label="Navigasi Layanan TI">';
        foreach ($links as $key => [$label,$icon]) {
            if ($key === 'users' && !Session::haveRight('user', READ)) { continue; }
            if ($key === 'Computer') {
                $assets = array_filter(['Computer','Monitor','Printer'], static fn($type) => Session::haveRight(strtolower($type), READ));
                if ($assets) {
                    echo '<details class="lti-assets"' . (in_array($page, ['Computer','Monitor','Printer'], true) ? ' open' : '') . '><summary><i aria-hidden="true" class="ti ti-box"></i>Asset</summary><div class="lti-asset-links">';
                    foreach ($assets as $type) {
                        echo '<a' . ($type === $page ? ' aria-current="page" class="active"' : '') . ' href="' . $h(self::url($type)) . '"><i aria-hidden="true" class="ti ' . $links[$type][1] . '"></i>' . $h($type) . '</a>';
                    }
                    echo '</div></details>';
                }
            }
            if (in_array($key, ['Computer','Monitor','Printer'], true)) { continue; }
            if (in_array($key, ['incident','report'], true) && !Ticket::canView()) { continue; }
            echo '<a' . ($key === $page ? ' aria-current="page" class="active"' : '') . ' href="' . $h(self::url($key)) . '"><i aria-hidden="true" class="ti ' . $icon . '"></i>' . $h($label) . '</a>';
        }
        echo '</nav>';
        if (self::admin()) { echo '<div class="lti-developer"><strong>Developer</strong><p>Halaman asli GLPI</p><a href="' . $h(self::native('/front/central.php?legacy=1')) . '">〈/〉 Buka GLPI</a></div>'; }
        echo '</aside><main class="lti-main"><div class="lti-top"><span>Layanan TI / ' . $h($links[$page][0] ?? 'Dashboard') . '</span><span>' . $h($_SESSION['glpifriendlyname'] ?? $_SESSION['glpiname'] ?? '') . ' · ' . $h(Dropdown::getDropdownName('glpi_entities', (int) ($_SESSION['glpiactive_entity'] ?? 0))) . '</span></div><div class="lti-content">';
    }
    public static function liveTickets(string $page): void
    {
        if (!Ticket::canView() || !in_array($page, ['dashboard', 'incident', 'request'], true)) {
            return;
        }
        $web = Plugin::getWebDir('layananit');
        echo '<aside class="lti-ticket-alerts" aria-live="polite" data-ticket-feed="' . self::h($web . '/front/ticket-feed.php')
            . '" data-after="' . PluginLayananitTicketFeed::baseline() . '" data-view="' . self::h($page)
            . '" data-ticket-url="' . self::h(self::native('/front/ticket.form.php?id=')) . '"></aside>';
        echo '<script src="' . self::h($web . '/public/ticket-feed.js?v=20261120') . '" defer></script>';
    }

    public static function footer(): void { echo '<footer class="lti-footer">Layanan TI · Data mengikuti hak akses dan entity GLPI.</footer></div></main></div>'; }
    public static function requestRows(string $q): array
    {
        if (!self::requestAvailable()) { return []; }
        require_once dirname(__DIR__, 2) . '/itrequest/inc/view.class.php';
        $s = PluginItrequestService::class;
        $rows = $s::rows('requests', ['entities_id' => $s::entity()], ['ORDER' => 'id DESC', 'LIMIT' => 201]);
        $visible = [];
        foreach ($rows as $r) {
            try { $s::get((int) $r['id']); } catch (RuntimeException $e) { continue; }
            $p = json_decode($r['payload'], true) ?: [];
            if ($q !== '' && mb_stripos(PluginItrequestView::number($r) . ' ' . ($p['title'] ?? '') . ' ' . ($p['location'] ?? '') . ' ' . ($p['_glpi_ticket']['fields']['name'] ?? '') . ' ' . ($p['_glpi_ticket']['id'] ?? ''), $q) === false) { continue; }
            $visible[] = [$r,$p];
        }
        return $visible;
    }
    public static function requests(string $q): void
    {
        echo '<section class="lti-card"><div class="lti-section"><h2>Antrean Request IT</h2><a class="lti-button" href="' . self::h(self::native('/plugins/itrequest/front/index.php?tab=new')) . '">Buat Request</a></div>';
        if (!self::requestAvailable()) { echo '<p>Plugin Request IT belum aktif. Aktifkan plugin yang sudah tersedia untuk membuka antrean.</p></section>'; return; }
        self::search('request', $q);
        self::requestTable($q);
        echo '</section>';
    }

    public static function requestTable(string $q): void
    {
        $rows = self::requestRows($q);
        echo '<div data-live-requests><p class="lti-muted">Maksimal 200 pengajuan terbaru yang dapat Anda akses. Target dan SLA belum dihitung pada tampilan ini.</p><div class="lti-scroll"><table><thead><tr><th>Nomor / judul</th><th>Layanan</th><th>Cabang</th><th>Status</th><th>PIC</th></tr></thead><tbody>';
        foreach (array_slice($rows, 0, 200) as [$r,$p]) {
            $id = (int) ($p['_glpi_ticket']['id'] ?? 0);
            $link = PluginItrequestView::url() . '?id=' . (int) $r['id'];
            $number = PluginItrequestView::number($r);
            if ($id && (new Ticket())->can($id, READ)) {
                $link = self::native('/front/ticket.form.php?id=' . $id);
                $number = '#' . $id;
            }
            echo '<tr><td><a href="' . self::h($link) . '">' . self::h($number) . '</a><br>' . PluginItrequestView::title($p)
                . '</td><td>' . self::h(PluginItrequestWorkflow::TYPES[$p['type'] ?? ''] ?? ($p['type'] ?? '—'))
                . '</td><td>' . (empty($p['_glpi_ticket']) ? self::h($p['location'] ?? '—') : '')
                . '</td><td><span class="lti-badge">' . self::h(PluginItrequestWorkflow::STATES[$r['status']] ?? $r['status'])
                . '</span></td><td>' . self::h(PluginItrequestView::name((int) $r['assigned_id'])) . '</td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="5">Tidak ada pengajuan yang sesuai dan dapat diakses.</td></tr>'; }
        echo '</tbody></table></div></div>';
    }
    public static function search(string $page, string $q): void
    {
        echo '<form class="lti-search" method="get"><input type="hidden" name="page" value="' . self::h($page) . '"><label class="visually-hidden" for="lti-query">Cari</label><input id="lti-query" name="q" maxlength="100" placeholder="Cari nomor, judul atau cabang…" value="' . self::h($q) . '"><button class="lti-button">Cari</button></form>';
    }
    public static function nativeList(string $type): void
    {
        $rights = ['Ticket'=>'ticket','Computer'=>'computer','Monitor'=>'monitor','Printer'=>'printer','User'=>'user'];
        if (!isset($rights[$type]) || !$type::canView()) { throw new Glpi\Exception\Http\AccessDeniedHttpException(); }
        echo '<section class="lti-card lti-native">';
        if ($type === 'Ticket') {
            echo '<div class="search_page row" data-testid="search-page"><div class="col search-container" data-glpi-search-container>';
            self::incidentSearch(false);
            echo '</div></div>';
        } else {
            Search::show($type);
        }
        echo '</section>';
    }
    public static function incidentSearch(bool $rowsOnly): void
    {
        if (!Ticket::canView()) {
            throw new Glpi\Exception\Http\AccessDeniedHttpException();
        }
        if (!isset($_GET['criteria']) && !$rowsOnly) {
            $_GET['criteria'] = [['field' => 14, 'searchtype' => 'equals', 'value' => Ticket::INCIDENT_TYPE]];
            $_GET['reset'] = 'reset';
        }
        $session = $_SESSION;
        $input = $_GET;
        unset($input['_ticket_rows']);
        $params = Search::manageParams('Ticket', $input);
        $params['target'] = self::url('incident');
        $params['display_type'] = Search::HTML_OUTPUT;
        $params['execute_search'] = true;
        if (!$rowsOnly) {
            Search::showGenericSearch('Ticket', $params);
        }
        if ($rowsOnly) {
            try {
                Search::showList('Ticket', $params);
            } finally {
                $_SESSION = $session;
            }
            return;
        }
        Search::showList('Ticket', $params);
    }

    public static function incidentQueue(string $scope, array $rows): void
    {
        $filters = http_build_query([
            'criteria' => PluginLayananitTicketScope::criteria($scope, PluginLayananitTicketScope::ACTIVE),
            'is_deleted' => 0,
            'reset' => 'reset',
            'sort' => 2,
            'order' => 'DESC',
        ]);
        echo '<section class="lti-card lti-incident" data-live-incidents><div class="lti-section"><h2>Antrean Incident</h2><a href="'
            . self::h(self::url('incident') . '&' . $filters) . '">Lihat semua →</a></div>'
            . '<div class="lti-scroll"><table><thead><tr><th>Nomor / judul</th><th>Status</th><th>Prioritas</th>'
            . '<th>Tim Penanganan</th><th>PIC</th><th>Level</th></tr></thead><tbody>';
        $ticket = new Ticket();
        $hasRows = false;
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (!$ticket->can($id, READ) || !empty($ticket->fields['is_deleted'])) {
                continue;
            }
            $hasRows = true;
            $fields = $ticket->fields;
            $link = '<a href="' . self::h(self::native('/front/ticket.form.php?id=' . $id)) . '">#' . $id . '</a>';
            $status = (int) $fields['status'];
            $groups = self::assignmentNames($ticket->getGroups(CommonITILActor::ASSIGN), 'groups_id',
                static fn(int $id) => Dropdown::getDropdownName('glpi_groups', $id));
            $users = self::assignmentNames($ticket->getUsers(CommonITILActor::ASSIGN), 'users_id',
                static fn(int $id) => getUserName($id));
            echo '<tr><td>' . PluginLayananitTicketFormat::cell($link, $fields['name'], PluginLayananitTicketFormat::describe($fields))
                . '</td><td><span class="lti-badge lti-status-' . $status . '">' . self::h(Ticket::getStatus($status))
                . '</span></td><td>' . self::h(Ticket::getPriorityName((int) $fields['priority']))
                . '</td><td>' . self::h($groups) . '</td><td>' . self::h($users) . '</td><td>—</td></tr>';
        }
        if (!$hasRows) {
            $message = 'Tidak ada Incident aktif dalam cakupan ini.';
            if ($scope === 'team') {
                $message = PluginLayananitTicketScope::hasTeam()
                    ? 'Tidak ada tiket aktif untuk tim Anda' : 'Anda belum tergabung dalam tim';
            }
            echo '<tr><td colspan="6">' . self::h($message) . '</td></tr>';
        }
        echo '</tbody></table></div><p class="lti-muted">Maksimal delapan Incident aktif terbaru.</p></section>';
    }

    private static function assignmentNames(array $actors, string $key, callable $label): string
    {
        $names = [];
        foreach (array_unique(array_column($actors, $key)) as $id) {
            if ($id > 0 && ($name = $label((int) $id))) {
                $names[] = $name;
            }
        }
        return $names ? implode(', ', $names) : '—';
    }

    public static function ticketSummary(string $scope, array $active): void
    {
        $canView = Ticket::canView();
        $count = static function (string $filter, array $statuses) use ($scope, $active, $canView): string {
            if (!$canView) { return '—'; }
            $data = $filter === $scope && $statuses === PluginLayananitTicketScope::ACTIVE
                ? $active : PluginLayananitTicketScope::search($filter, $statuses);
            return (string) ($data['totalcount'] ?? 0);
        };
        echo '<nav class="lti-actions lti-scopes" aria-label="Cakupan tiket">';
        foreach (PluginLayananitTicketScope::LABELS as $key => $label) {
            $selected = $key === $scope;
            echo '<a class="lti-button' . ($selected ? '' : ' secondary') . '"'
                . ($selected ? ' aria-current="page"' : '') . ' href="' . self::h(self::url() . '&scope=' . $key)
                . '">' . $label . ' · <span data-ticket-count="'
                . $key . '">' . $count($key, PluginLayananitTicketScope::ACTIVE) . '</span></a>';
        }
        echo '</nav><div class="lti-summary">';
        $cards = [
            ['Tiket Aktif', 'ti-ticket', PluginLayananitTicketScope::ACTIVE],
            ['Baru', 'ti-file', [1]],
            ['Diproses', 'ti-refresh', [2, 3]],
            ['Menunggu', 'ti-clock', [4]],
            ['Selesai', 'ti-circle-check', [5, 6]],
        ];
        foreach ($cards as $key => [$label, $icon, $statuses]) {
            echo '<div class="lti-card lti-stat"><i aria-hidden="true" class="ti ' . $icon . '"></i><div><span>'
                . $label . '</span><strong data-ticket-count="status-' . $key . '">' . $count($scope, $statuses)
                . '</strong></div></div>';
        }
        echo '</div>';
    }

    public static function dashboard(): void
    {
        echo '<div class="lti-title"><div><h1>Dashboard Tiket</h1><p>Pantau antrean dan penanganan layanan TI.</p></div><div class="lti-actions"><a class="lti-button" href="' . self::h(self::native('/front/ticket.form.php')) . '">＋ Buat Incident</a><a class="lti-button secondary" href="' . self::h(self::native('/plugins/itrequest/front/index.php?tab=new')) . '">Buat Request</a></div></div>';
        $scope = PluginLayananitTicketScope::selected($_GET['scope'] ?? null);
        $active = Ticket::canView() ? PluginLayananitTicketScope::search($scope, PluginLayananitTicketScope::ACTIVE, 8) : [];
        self::ticketSummary($scope, $active);
        echo '<div class="lti-dashboard-grid"><div class="lti-primary">';
        if (Ticket::canView()) {
            self::incidentQueue($scope, $active['rows'] ?? []);
        }
        self::requests('');
        echo '</div><aside class="lti-secondary">';
        echo '<section class="lti-card lti-incident"><h2>Inventaris ' . self::h(Dropdown::getDropdownName('glpi_entities', (int) ($_SESSION['glpiactive_entity'] ?? 0))) . '</h2><div class="lti-actions">';
        foreach (['Computer','Monitor','Printer'] as $type) {
            if (!$type::canView()) { continue; }
            $data = Search::getDatas($type, ['start' => 0, 'list_limit' => 1, 'is_deleted' => 0, 'criteria' => []], [2]);
            echo '<a class="lti-button secondary" href="' . self::h(self::url($type)) . '">' . self::h($type) . ' · ' . (int) ($data['data']['totalcount'] ?? 0) . '</a>';
        }
        echo '</div><p class="lti-muted">Aset yang dapat Anda akses, tanpa data di Trash.</p></section>';
        echo '<section class="lti-card"><h2>Tindak lanjut</h2><p class="lti-muted">Kelola pengajuan layanan yang membutuhkan persetujuan Anda.</p><a class="lti-button secondary" href="' . self::h(self::native('/plugins/itrequest/front/index.php?tab=approval')) . '">Persetujuan Saya <i class="ti ti-arrow-right" aria-hidden="true"></i></a></section>';
        echo '</aside></div>';
    }
}
