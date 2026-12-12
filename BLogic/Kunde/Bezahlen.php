<?php
namespace Kunde;
use PDO as PDO;

require_once BASIS_DIR.'/Tools/Filter.php';
use Tools\Filter as Fltr;
require_once BASIS_DIR.'/Tools/User.php';
use Tools\User as User;
require_once BASIS_DIR.'/BLogic/Kurse/Seasons.php';
use Kurse\Seasons as Seasons;

class Bezahlen
{
    public function showKundeById($kId)
    {
        $dbh = \MVC\DBFactory::getDBH();
        if(!$dbh)
        {
            echo "no Connection to DB";
            return FALSE;
        }
        if(empty($_POST['s_season']))
        {
            $curSeason = Seasons::getActiveSeasonId();
        }
        else
        {
            $curSeason = (int)$_POST['s_season'];
        }

        $q = "SELECT k.*, zd.*, pm.payment_name, pm.logo_file, GROUP_CONCAT(empf.vorname,' ', empf.name) as empfohlenDurch"
            . " FROM kunden as k LEFT JOIN payment_data as zd USING(kndId)"
            . " LEFT JOIN payment_methods as pm USING(payment_id)"
            . " LEFT JOIN kunden as empf ON empf.kndId=k.empfohlenId"
            . " WHERE k.kndId=:kndId";

        $qk = "SELECT khk.*, k.*, l.name, l.vorname"
                .", group_concat('{\"wochentag\":\"',st.wochentag,'\",\"time\":\"', TIME_FORMAT(st.anfang, '%H:%i'),' - ', TIME_FORMAT(st.ende, '%H:%i'),'\"}' SEPARATOR',') as termin"
                .", season.season_name"
            . " FROM kundehatkurse as khk LEFT JOIN kurse as k USING(kurId) LEFT JOIN lehrer as l USING(lehrId)"
            . " LEFT JOIN stundenplan as st USING(kurId)"
            . " LEFT JOIN seasons as season ON season.season_id=khk.season_id"
            . " WHERE khk.kndId=:kndId AND khk.season_id=:season AND st.season_id = :season"
            . " GROUP BY khk.kurId"
            . " ORDER By khk.kurId DESC";

        $qr = "SELECT r.*, SUM(rndBetrag) as summe, group_concat(k.kurName SEPARATOR '; ') as kurse"
            ." FROM rechnungen as r LEFT JOIN rechnungsdaten as rnd USING(rnId)"
            ." LEFT JOIN kurse as k USING (kurId)"
            ." WHERE kndId=:kndId"
            ." GROUP BY r.rnId"
            ." ORDER BY r.rnMonat DESC, r.rnId DESC";

        $qEmpf = "SELECT kndId, kundenNummer, vorname, name FROM kunden WHERE empfohlenId=:kndId";

        $kndAr = array(":kndId" => $kId);

        try {
            $sth = $dbh->prepare($q);
            $sth->execute($kndAr);
            $res = $sth->fetch(PDO::FETCH_ASSOC, 1);

            $sth = $dbh->prepare($qk);
            $sth->execute(array(":kndId" => $kId, ':season' => $curSeason));
            $ures = $sth->fetchAll(PDO::FETCH_ASSOC);

            $stundenplanModel = new \Stundenplan\StundenplanModel();
            $ures = $stundenplanModel->updateSeasonalData($ures);

            $sth = $dbh->prepare($qr);
            $sth->execute($kndAr);
            $rres = $sth->fetchAll(PDO::FETCH_ASSOC);

            $sth = $dbh->prepare($qEmpf);
            $sth->execute($kndAr);
            $empfRes = $sth->fetchAll(PDO::FETCH_ASSOC);
        }
        catch (Exception $ex) {
            print $ex;
            return FALSE;
        }

        include_once BASIS_DIR .'/Templates/Kunde/KundeBezahlenById.tmpl.php';
        return;
    }

    public function ajaxGetFormular()
    {
        $kndId = "";
        $fehler = "";
        $output = array();

        if(!isset($_POST['kndId']) OR empty($_POST['kndId']))
        {
            $fehler .= "kndId fehlt.\n";
        }
        else
        {
            $kndId = Fltr::deleteSpace($_POST['kndId']);
            if(!Fltr::isInt($_POST['kndId']))
            {
                $fehler .= "kndId ist kein Integer";
            }
        }
        $dbh = \MVC\DBFactory::getDBH();
        if(!$dbh)
        {
            echo "no Connection to DB";
            return FALSE;
        }
        $eIds = '';
        foreach ($_POST['eIds'] as $e)
        {
            $eIds .= Fltr::deleteSpace($e);
            $eIds .= ',';
        }
        $eIds = substr($eIds, 0, -1);
        $qe = "SELECT khk.*, k.*, season.season_name FROM kundehatkurse as khk LEFT JOIN kurse as k USING(kurId) LEFT JOIN seasons as season USING(season_id)"
            . " WHERE kndId=$kndId AND eintrId IN ($eIds)";
        $res = array();

        try
        {
            $sth = $dbh->query($qe);
            $res = $sth->fetchAll(PDO::FETCH_ASSOC);

            $stdModel = new \Stundenplan\StundenplanModel();
			$res = $stdModel->updateSeasonalData($res);

        } catch (Exception $ex) {
            $output['status'] = 'pdo: error';
            $output['message'] = $ex;
            header("Content-type: application/json");
            exit(json_encode($output));
        }

        $kurse = "<table>";
        $kurse .= "<th>Schuljahr</th><th>Kurs</th><th>Preis</th><th>SonderPreis</th><th>Betrag</th>";
        foreach($res as $r)
        {
            $kurse .= "<tr>";
            //Season
            $kurse .= "<td>".$r['season_name']."</td>";
            //Name
            $kurse .= "<td>".$r['kurName']."</td>";
            //Preis
            $kurse .= "<td>".$r['kurPreis'];
            $kurse .= $r['kurIsStdPreis'] > 0 ? ' pro Stunde' : ' pro Monat';
            $kurse .= "</td>";
            //SonderPreis
            $kurse .= "<td>";
            if(!empty($r['sonderPreis']))
            {
                $kurse .= $r['sonderPreis'];
                $kurse .= $r['kurIsStdPreis'] > 0 ? ' pro Stunde' : ' pro Monat';
            }
            $kurse .= "</td>";
            //Betrag
            $v = $r['sonderPreis'] ? $r['sonderPreis'] : $r['kurPreis'];
            $kurse .= "<td><input class='inputPreis' type='text' name='eintrId[".$r['eintrId']."]' value='$v' /></td>";
            $kurse .= "</tr>";
        }
        $kurse .= "</table>";

        $output['status'] = 'ok';
        $output['kurseTable'] = $kurse;
        header("Content-type: application/json");
        exit(json_encode($output));
    }

    public function ajaxConfirmRechnung()
    {
        $fehler = "";
        $output = array();
        $rnKomm = '';
        $kurId = array();

        if(!isset($_POST['kndId']) OR empty($_POST['kndId']))
        {
            $fehler .= "kndId fehlt.\n";
        }
        else
        {
            $kndId = Fltr::deleteSpace($_POST['kndId']);
            if(!Fltr::isInt($_POST['kndId']))
            {
                $fehler .= "kndId ist kein Integer.\n";
            }
        }

        if(!isset($_POST['rnMonat']) OR empty($_POST['rnMonat']))
        {
            $fehler .= "Monat und Jahr fehlen.\n";
        }
        else
        {
            $rnMonat = Fltr::deleteSpace($_POST['rnMonat']);
            if(preg_match("/^\d\d\.\d\d\d\d$/D", $rnMonat))
            {
                $rnMonat = "10.".$rnMonat;
                if(Fltr::isDate($rnMonat))
                {
                    $rnMonat = Fltr::strToSqlDate($rnMonat);
                }
                else
                {
                    $fehler .= "Das Datum existiert nicht: $rnMonat\n";
                }
            }
            else
            {
                $fehler .= "Zahlungsmonat sit falsch eingegeben. (z.B. 09.2020)\n";
            }
        }

        if (isset($_POST['rnKomm']))
        {
            $rnKomm = Fltr::filterStr($_POST['rnKomm']);
        }
    //Summe der Beträgen wird zugeordnet
        if(empty($_POST['eintrId']) || !is_array($_POST['eintrId']))
        {
            $fehler .= "Kurs-IDs fehlen.\n";
        }
        else
        {
            foreach($_POST['eintrId'] as $k=>$v)
            {
                $tk = Fltr::deleteSpace($k);
                $tv = str_replace(',', '.', Fltr::deleteSpace($v));
                if(Fltr::isInt($tk) AND Fltr::isPrice($tv))
                {
                    $kurId[$tk] = $tv;
                }
                else
                {
                    $fehler .= "Falscher KursID oder Betrag: $tk => $tv\n";
                }
            }
        }

        if(!empty($fehler))
        {
            $output['status'] = 'Fehler.';
            $output['info'] = $fehler;
            header("Content-type: application/json");
            exit(json_encode($output));
        }

        $dbh = \MVC\DBFactory::getDBH();
        if(!$dbh)
        {
            echo "no Connection to DB";
            return FALSE;
        }

        $res = array();
        $tln = array();
        $summe = array_sum($kurId);
        $kurIds = implode(',', array_fill(0, count($kurId), '?'));

        $q = "SELECT khk.eintrId, k.*, season.season_name FROM kurse as k JOIN kundehatkurse as khk USING(kurId) LEFT JOIN seasons as season USING(season_id) WHERE khk.kndId = ? AND khk.eintrId IN($kurIds)";

        $q2 = "SELECT * FROM kunden WHERE kndId = ?";

        try
        {
            $sth = $dbh->prepare($q);
            $sth->execute(array_merge([$kndId], array_keys($kurId)));
            $res = $sth->fetchAll(PDO::FETCH_ASSOC);
            if (count($res) !== count($kurId)) {
                http_response_code(422);
                echo 'Bitte prüfen Sie die Kursauswahl.';
                return;
            }
            $sth = $dbh->prepare($q2);
            $sth->execute([$kndId]);
            $tln = $sth->fetch(PDO::FETCH_ASSOC, 1);

        } catch (\PDOException $ex) {
            http_response_code(500);
            error_log('Rechnung prüfen: ' . $ex->getCode());
            return;
        }

        $curMtb = User::getCurrentUserInfo();

        include_once BASIS_DIR .'/Templates/Formulare/ConfirmQuittung.01.tmpl.php';
        return;
    }

    public function ajaxSaveRechnung()
    {
        $fehler = "";
        $output = array();
        $rnKomm = '';
        $eintrId = [];

        if(!isset($_POST['kndId']) OR empty($_POST['kndId']))
        {
            $fehler .= "kndId fehlt.\n";
        }
        else
        {
            $kndId = Fltr::deleteSpace($_POST['kndId']);
            if(!Fltr::isInt($_POST['kndId']))
            {
                $fehler .= "kndId ist kein Integer.\n";
            }
        }

        if(!isset($_POST['rnMonat']) OR empty($_POST['rnMonat']))
        {
            $fehler .= "Monat und Jahr fehlen.\n";
        }
        else
        {
            $rnMonat = Fltr::deleteSpace($_POST['rnMonat']);
            if(preg_match("/^\d\d\.\d\d\d\d$/D", $rnMonat))
            {
                $rnMonat = "10.".$rnMonat;
                if(Fltr::isDate($rnMonat))
                {
                    $rnMonat = Fltr::strToSqlDate($rnMonat);
                }
                else
                {
                    $fehler .= "Das Datum existiert nicht: $rnMonat\n";
                }
            }
            else
            {
                $fehler .= "Zahlungsmonat ist falsch eingegeben. (z.B. 09.2020)\n";
            }
        }

        if (isset($_POST['rnKomm']))
        {
            $rnKomm = Fltr::filterStr($_POST['rnKomm']);
        }

        if(empty($_POST['eintrId']) || !is_array($_POST['eintrId']))
        {
            $fehler .= "Kurs-IDs fehlen.\n";
        }
        else
        {
            foreach($_POST['eintrId'] as $k=>$v)
            {
                $tk = Fltr::deleteSpace($k);
                $tv = str_replace(',', '.', Fltr::deleteSpace($v) );
                if(Fltr::isInt($tk) AND Fltr::isPrice($tv))
                {

                    $eintrId[$tk] = $tv;
                }
                else
                {
                    $fehler .= "Falscher KursID oder Betrag: $tk => $tv\n";
                }
            }
        }

        $mtId = User::getCurrentUserId();
        if(!$mtId)
        {
            $fehler .= "Aktueller mitarbeiter konnte nicht festgestellt werden (mtId).";
        }

        if(!empty($fehler))
        {
            $output['status'] = 'Fehler.';
            $output['info'] = $fehler;
            header("Content-type: application/json");
            exit(json_encode($output));
        }

        header("Content-Type: application/json");
        $dbh = \MVC\DBFactory::getDBH();
        $placeholders = implode(',', array_fill(0, count($eintrId), '?'));
        try {
            $dbh->beginTransaction();
            $statement = $dbh->prepare("SELECT eintrId, kurId, season_id FROM kundehatkurse
                WHERE kndId = ? AND eintrId IN ($placeholders) FOR UPDATE");
            $statement->execute(array_merge([$kndId], array_keys($eintrId)));
            $courses = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (count($courses) !== count($eintrId)) {
                $dbh->rollBack();
                exit(json_encode(['status' => 'Fehler.', 'info' => 'Bitte prüfen Sie die Kursauswahl.']));
            }

            $invoice = $dbh->prepare("INSERT INTO rechnungen (kndId, rnMonat, rnKomm, mtId, rnErstelltAm)
                VALUES (?, ?, ?, ?, NOW())");
            $invoice->execute([$kndId, $rnMonat, $rnKomm, $mtId]);
            $rnId = $dbh->lastInsertId();
            $item = $dbh->prepare("INSERT INTO rechnungsdaten (rnId, kurId, season_id, rndBetrag)
                VALUES (?, ?, ?, ?)");
            foreach ($courses as $course) {
                $item->execute([$rnId, $course['kurId'], $course['season_id'], $eintrId[$course['eintrId']]]);
            }
            $dbh->commit();
        } catch (\Throwable $ex) {
            if ($dbh->inTransaction()) {
                $dbh->rollBack();
            }
            error_log('Rechnung speichern: ' . $ex->getCode());
            exit(json_encode(['status' => 'Fehler.', 'info' => 'Rechnung konnte nicht gespeichert werden.']));
        }

        // PDF creation is a separate request. Retrying it must never insert another invoice.
        echo json_encode(['status' => 'ok', 'rnId' => $rnId, 'info' => 'Rechnung wurde gespeichert.']);
    }
}
