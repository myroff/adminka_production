<?php
namespace Kunde\Models;

use PDO;

final class Rechnungskalender
{
    public function load(PDO $db, int $clientId, array $courses): array
    {
        $years = [];
        $start = $end = null;
        $invalidPeriod = false;
        foreach ($courses as $course) {
            $from = $course['von'];
            $to = $course['bis'];
            // Historic entries can contain a two-digit year stored as 00xx.
            if (!$from || !$to || $from > $to || $from < '1900-01-01' || $to > '2100-12-31') {
                $invalidPeriod = true;
                continue;
            }
            $start = min($start ?? $from, $from);
            $end = max($end ?? $to, $to);
            // Mark only months covered by an actual enrollment, excluding gaps.
            for ($year = (int)substr($from, 0, 4); $year <= (int)substr($to, 0, 4); $year++) {
                $first = $year === (int)substr($from, 0, 4) ? (int)substr($from, 5, 2) : 1;
                $last = $year === (int)substr($to, 0, 4) ? (int)substr($to, 5, 2) : 12;
                for ($month = $first; $month <= $last; $month++) {
                    $years[$year][$month]['enrolled'] = true;
                }
            }
        }

        $sql = "SELECT r.rnId, YEAR(r.rnMonat) AS yr, MONTH(r.rnMonat) AS mo, r.rnKomm,
                       d.rndId, ROUND(d.rndBetrag * 100) AS cents, k.kurName
                FROM rechnungen r
                LEFT JOIN rechnungsdaten d ON d.rnId = r.rnId
                LEFT JOIN kurse k ON k.kurId = d.kurId
                WHERE r.kndId = ?
                ORDER BY r.rnMonat DESC, r.rnId DESC, d.rndId";
        $statement = $db->prepare($sql);
        $statement->execute([$clientId]);
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $monthData = &$years[(int)$row['yr']][(int)$row['mo']];
            $invoice = &$monthData['invoices'][$row['rnId']];
            if (!$invoice) {
                $invoice = ['comment' => $row['rnKomm'], 'items' => [], 'total' => 0];
            }
            if ($row['rndId'] !== null) {
                $invoice['items'][] = ['name' => $row['kurName'], 'cents' => (int)$row['cents']];
                $invoice['total'] += (int)$row['cents'];
            }
            $monthData['total'] = ($monthData['total'] ?? 0) + (int)$row['cents'];
            unset($monthData, $invoice);
        }
        krsort($years);
        $currentYear = (int)date('Y');
        $expanded = isset($years[$currentYear]) ? $currentYear : array_key_first($years);
        return compact('years', 'start', 'end', 'expanded', 'invalidPeriod');
    }
}
