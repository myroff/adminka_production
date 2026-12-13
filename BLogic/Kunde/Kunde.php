<?php
namespace Kunde;

use Kurse\Seasons;
use MVC\DBFactory;
use PDO;
use Viewer\Viewer;

class Kunde
{
    private const PRINT_COLUMNS = [
        'kndnr' => ['Knd.-Nr.', 'k.kundenNummer'],
        'anrede' => ['Anrede', 'k.anrede'],
        'vorname' => ['Vorname', 'k.vorname'],
        'name' => ['Nachname', 'k.name'],
        'alter' => ['Alter', 'TIMESTAMPDIFF(YEAR, k.geburtsdatum, CURDATE())'],
        'geburtsdatum' => ['Geburtsdatum', 'k.geburtsdatum'],
        'telefon' => ['Telefon', 'k.telefon'],
        'handy' => ['Handy', 'k.handy'],
        'email' => ['E-Mail', 'k.email'],
    ];

    private function filters(): array
    {
        $filters = KundenSuche::filters($_GET, [
            'kur_name', 's_lehrId', 'wochentag', 'zeit', 'showIntegra', 'abgemeldet', 's_season',
        ]);
        $filters['s_season'] = $filters['s_season'] ?? (string) Seasons::getActiveSeasonId();
        return $filters;
    }

    // List and print share the same selection, including old first/last name bookmarks.
    private function selection(array $filters): array
    {
        $from = ' FROM kunden k
            LEFT JOIN kundehatkurse kc USING (kndId)
            LEFT JOIN payment_data pd ON pd.kndId = k.kndId
            LEFT JOIN payment_methods pm ON pm.payment_id = pd.payment_id
            LEFT JOIN kurse kr USING (kurId)
            LEFT JOIN lehrer l USING (lehrId)
            LEFT JOIN stundenplan st ON kc.season_id = st.season_id AND kc.kurId = st.kurId';
        [$where, $params] = KundenSuche::nameConditions($filters);
        if (isset($filters['kur_name'])) {
            $where[] = 'kr.kurName LIKE ?';
            $params[] = $filters['kur_name'] . '%';
        }
        foreach (['s_lehrId' => 'l.lehrId = ?', 'wochentag' => 'st.wochentag = ?',
                  'zeit' => 'TIME(?) BETWEEN st.anfang AND st.ende'] as $key => $condition) {
            if (isset($filters[$key])) {
                $where[] = $condition;
                $params[] = $filters[$key];
            }
        }
        if (empty($filters['showIntegra'])) {
            $where[] = "k.kundenNummer NOT LIKE 'i%'";
        }
        if ($filters['s_season'] !== '-1') {
            if ($filters['s_season'] !== '') {
                $where[] = 'kc.season_id = ?';
                $params[] = (int) $filters['s_season'];
            }
            if (empty($filters['abgemeldet'])) {
                $where[] = 'CURDATE() BETWEEN kc.von AND kc.bis';
            }
        }
        return [$from . ($where ? ' WHERE ' . implode(' AND ', $where) : ''), $params];
    }

    public function showList()
    {
        $db = DBFactory::getDBH();
        header('Cache-Control: private, no-store');
        header('Vary: X-Swiff-View', false);
        $partial = ($_SERVER['HTTP_X_SWIFF_VIEW'] ?? '') === 'kunden-results';
        $classic = !$partial && KundenAnsicht::isClassic('kundenListe');
        $filters = $this->filters();
        [$selection, $params] = $this->selection($filters);
        $count = $db->prepare('SELECT COUNT(DISTINCT k.kndId)' . $selection);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pagination = KundenSuche::pagination($total, $_GET);
        ['size' => $size, 'offset' => $offset, 'page' => $page] = $pagination;
        // The classic table displays the complete selection, as before.
        $limit = $classic ? '' : " LIMIT $size OFFSET $offset";
        $order = KundenSuche::order($filters['sort']);
        $sql = "SELECT k.kndId, k.kundenNummer, k.anrede, k.vorname, k.name, k.geburtsdatum,
                k.strasse, k.strNr, k.plz, k.stadt, k.handy, k.telefon, k.email, k.istFotoErlaubt,
                TIMESTAMPDIFF(YEAR, k.geburtsdatum, CURDATE()) AS age,
                MAX(CURDATE() BETWEEN kc.von AND kc.bis) AS active,
                MIN(kc.eintrId) AS matchedCourse,
                pm.payment_name AS payment, pm.logo_file AS paymentLogo
                $selection GROUP BY k.kndId ORDER BY $order$limit";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $season = (int) $filters['s_season'];
        $courses = (new Models\ClientsCourses())->getCoursesByClient(
            array_column($clients, 'kndId'), $season > 0 ? $season : null
        );
        foreach ($clients as $index => $client) {
            $clients[$index]['paymentLogo'] = KundenSuche::paymentLogo($client['paymentLogo']);

            $items = $courses[$client['kndId']] ?? [];
            $clients[$index]['courses'] = $items;
            if ($classic) {
                continue;
            }
            foreach ($items as $course) {
                if ($course['eintrId'] != $client['matchedCourse']) {
                    continue;
                }
                $clients[$index]['course'] = $course;
                foreach ($course['stundenplan'] as $slot) {
                    if (isset($filters['wochentag']) && $filters['wochentag'] != $slot['wochentag']) {
                        continue;
                    }
                    $time = $filters['zeit'] ?? '';
                    if ($time && ($time < substr($slot['anfang'], 0, 5) || $time > $slot['ende'])) {
                        continue;
                    }
                    $clients[$index]['slot'] = $slot;
                    break;
                }
                break;
            }
        }

        $vars = compact('clients', 'filters', 'total') + $pagination;
        $vars['teachers'] = $db->query('SELECT lehrId, anrede, vorname, name FROM lehrer ORDER BY vorname, name')
            ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        $viewer = new Viewer();
        if ($partial) {
            $viewer->display('Kunde/KundenResults.twig', $vars);
            return;
        }
        $vars['pageName'] = 'Kundenliste';
        $vars['columns'] = array_map(static function ($field) {
            return $field[0];
        }, self::PRINT_COLUMNS);
        $vars['seasons'] = (new Seasons())->searchDates();
        $vars['filterCount'] = count(array_diff_key($filters, array_flip(['sort', 's_season', 'q'])));
        $vars['switchQuery'] = http_build_query($filters + [
            'view' => $classic ? 'modern' : 'classic',
            'size' => $size,
            'page' => $page,
        ]);
        $viewer->display($classic ? 'Kunde/KundenListeClassic.twig' : 'Kunde/KundenListe.twig', $vars);
    }

    public function printList()
    {
        $columns = [];
        foreach (self::PRINT_COLUMNS as $key => [$label, $expression]) {
            if (isset($_POST['print_' . $key])) {
                $columns[] = "$expression AS '$label'";
            }
        }
        if (!$columns) {
            echo 'Bitte wählen Sie mindestens eine Spalte zum Drucken aus.';
            return;
        }
        $filters = $this->filters();
        [$selection, $params] = $this->selection($filters);
        $sql = 'SELECT ' . implode(', ', $columns) . $selection .
            ' GROUP BY k.kndId ORDER BY ' . KundenSuche::order($filters['sort']);
        $stmt = DBFactory::getDBH()->prepare($sql);
        $stmt->execute($params);
        $arrayToPrint = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (is_string($_POST['print_titel'] ?? null) && $_POST['print_titel'] !== '') {
            $arrayToPrint['print_titel'] = $_POST['print_titel'];
        }
        include BASIS_DIR . '/Templates/PrintArray.tmpl.php';
    }
}
