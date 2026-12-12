<?php
namespace Kunde\Models;

use MVC\DBFactory;
use PDO;

class ClientsCourses
{
    public function getCourseData($clientsId, $seasonId)
    {
        if (!(int)$seasonId) {
            return [];
        }
        $courses = $this->getCoursesByClient([$clientsId], (int)$seasonId);
        return $courses[$clientsId] ?? [];
    }

    public function getCoursesByClient(array $clientIds, ?int $seasonId): array
    {
        if (!$clientIds) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($clientIds), '?'));
        $sql = "SELECT khk.*, k.*, st.stnPlId, st.wochentag, st.anfang, st.ende, st.raum
                FROM kundehatkurse AS khk
                JOIN kurse AS k USING (kurId)
                LEFT JOIN stundenplan AS st USING (season_id, kurId)
                WHERE khk.kndId IN ($placeholders)";
        if ($seasonId !== null) {
            $sql .= ' AND khk.season_id = ?';
            $clientIds[] = $seasonId;
        }
        $sql .= ' ORDER BY khk.kndId, khk.eintrId, st.wochentag, st.anfang, st.stnPlId';

        $statement = DBFactory::getDBH()->prepare($sql);
        $statement->execute($clientIds);
        $courses = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $client = $row['kndId'];
            $entry = $row['eintrId'];
            if (!isset($courses[$client][$entry])) {
                $course = $row;
                unset($course['stnPlId'], $course['wochentag'], $course['anfang'], $course['ende'], $course['raum']);
                $course['stundenplan'] = [];
                $courses[$client][$entry] = $course;
            }
            if ($row['stnPlId'] !== null) {
                $courses[$client][$entry]['stundenplan'][] = [
                    'kurId' => $row['kurId'],
                    'season_id' => $row['season_id'],
                    'wochentag' => $row['wochentag'],
                    'anfang' => $row['anfang'],
                    'ende' => $row['ende'],
                    'raum' => $row['raum'],
                ];
            }
        }
        return array_map('array_values', $courses);
    }
}
