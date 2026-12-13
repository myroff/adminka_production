<?php
namespace Kunde;

use MVC\DBFactory;
use PDO;

class KundeById
{
    public function show($kId)
    {
        header('Cache-Control: private, no-store');
        $classic = KundenAnsicht::isClassic('kundeById');
        $dbh = DBFactory::getDBH();
        if (!$dbh) {
            http_response_code(500);
            echo 'Keine Datenbankverbindung.';
            return;
        }

        $sql = "SELECT k.*, TIMESTAMPDIFF(YEAR, k.geburtsdatum, CURDATE()) AS age,
                       zd.payment_id, zd.kontoinhaber, zd.zdStrasse, zd.zdHausnummer, zd.zdPlz, zd.zdOrt,
                       zd.bankName, zd.iban, zd.bic, pm.payment_name AS payment, pm.logo_file AS paymentLogo,
                       CONCAT_WS(' ', empf.vorname, empf.name) AS empfohlenDurch
                FROM kunden k
                LEFT JOIN payment_data zd ON zd.kndId = k.kndId
                LEFT JOIN payment_methods pm ON pm.payment_id = zd.payment_id
                LEFT JOIN kunden empf ON empf.kndId = k.empfohlenId
                WHERE k.kndId = ?";
        $statement = $dbh->prepare($sql);
        $statement->execute([$kId]);
        $res = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$res) {
            http_response_code(404);
            echo 'Kunde nicht gefunden.';
            return;
        }

        $ures = $this->courses($dbh, $res['kndId']);
        $calendar = (new Models\Rechnungskalender())->load($dbh, $res['kndId'], $ures);
        $viewer = new \Viewer\Viewer();
        if ($classic) {
            include BASIS_DIR . '/Templates/Kunde/KundeById.tmpl.php';
            return;
        }

        $res['paymentLogo'] = KundenSuche::paymentLogo($res['paymentLogo']);
        $viewer->display('Kunde/Kundenakte.twig', [
            'pageName' => 'Kundenakte',
            'client' => $res,
            'lessons' => $ures,
            'current' => array_filter($ures, static function ($lesson) {
                return $lesson['status'] === 'Aktiv';
            }),
            'calendar' => $calendar,
            'comments' => CommentToolsHtml::getComments($res['kndId']),
        ]);
    }

    private function courses(PDO $db, int $id): array
    {
        $sql = "SELECT a.eintrId, a.von, a.bis, a.sonderPreis, a.khkIsStdPreis, a.khkKomm,
                       CASE WHEN CURDATE() BETWEEN a.von AND a.bis THEN 'Aktiv'
                            WHEN a.von > CURDATE() THEN 'Geplant' ELSE 'Beendet' END AS status,
                       s.season_name, CONCAT_WS(' ', k.kurName, c.course_name_suffix) AS kurName,
                       k.kurBeschreibung, l.name AS lName, l.vorname AS lVorname,
                       COALESCE(c.kurPreis, k.kurPreis) AS kurPreis,
                       COALESCE(c.kurIsStdPreis, k.kurIsStdPreis) AS kurIsStdPreis,
                       COALESCE(c.kurMinAlter, k.kurMinAlter) AS kurMinAlter,
                       COALESCE(c.kurMaxAlter, k.kurMaxAlter) AS kurMaxAlter,
                       COALESCE(c.kurMinKlasse, k.kurMinKlasse) AS kurMinKlasse,
                       COALESCE(c.kurMaxKlasse, k.kurMaxKlasse) AS kurMaxKlasse,
                       st.wochentag, TIME_FORMAT(st.anfang, '%H:%i') AS anfang,
                       TIME_FORMAT(st.ende, '%H:%i') AS ende, st.raum
                FROM kundehatkurse a
                LEFT JOIN kurse k ON k.kurId = a.kurId
                LEFT JOIN seasons s ON s.season_id = a.season_id
                LEFT JOIN course_to_seasons c ON c.kurId = a.kurId AND c.season_id = a.season_id
                LEFT JOIN lehrer l ON l.lehrId = COALESCE(NULLIF(c.lehrId, 0), k.lehrId)
                LEFT JOIN stundenplan st ON st.kurId = a.kurId AND st.season_id = a.season_id
                WHERE a.kndId = ?
                ORDER BY FIELD(status, 'Aktiv', 'Geplant', 'Beendet'), a.bis DESC,
                         kurName, a.eintrId, st.wochentag, st.anfang";
        $statement = $db->prepare($sql);
        $statement->execute([$id]);
        $courses = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $entry = $row['eintrId'];
            if (!isset($courses[$entry])) {
                $courses[$entry] = $row;
                $courses[$entry]['slots'] = [];
            }
            if ($row['wochentag']) {
                $courses[$entry]['slots'][] = [
                    'day' => $row['wochentag'],
                    'time' => $row['anfang'] . ' – ' . $row['ende'],
                    'room' => $row['raum'],
                ];
            }
        }
        return $courses;
    }
}
