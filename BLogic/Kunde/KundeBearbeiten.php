<?php
namespace Kunde;
use PDO as PDO;
#require_once BASIS_DIR.'/Tools/Filter.php';
use Tools\Filter as Fltr;
#require_once BASIS_DIR.'/BLogic/Kunde/Empfohlen.php';
use Kunde\Empfohlen as Empf;
#require_once BASIS_DIR.'/BLogic/Kurse/KursSelector.php';
use Kurse\KursSelector as KurSel;
#require_once BASIS_DIR.'/BLogic/Kunde/CommentToolsHtml.php';
use Kunde\CommentToolsHtml as CmntTlsHtml;

#require_once BASIS_DIR.'/Tools/TmplTools.php';
use Tools\TmplTools as TmplTls;

#require_once BASIS_DIR.'/BLogic/Payment/PaymentApi.php';
use Payment\PaymentApi as PaymentApi;

#require_once BASIS_DIR.'/BLogic/Kunde/ClientsCourses.php';
use Kunde\ClientsCourses as ClientsCourses;

//twig
require_once BASIS_DIR . '/Vendor/autoload.php';

class KundeBearbeiten
{
    public function showList()
    {
        header('Cache-Control: private, no-store');
        header('Vary: X-Swiff-View', false);
        $partial = ($_SERVER['HTTP_X_SWIFF_VIEW'] ?? '') === 'kunden-results';
        $classic = !$partial && KundenAnsicht::isClassic('kundenBearbeitenListe');
        $db = \MVC\DBFactory::getDBH();

        // Keep accepting the previous form's POST requests.
        $filters = KundenSuche::filters($_POST + $_GET, ['plz', 'stadt']);
        [$conditions, $params] = KundenSuche::nameConditions($filters);
        foreach (['plz', 'stadt'] as $key) {
            if (isset($filters[$key])) {
                $conditions[] = "k.$key LIKE ?";
                $params[] = $filters[$key] . '%';
            }
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = $db->prepare('SELECT COUNT(*) FROM kunden k' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pagination = KundenSuche::pagination($total, $_GET);
        ['size' => $size, 'offset' => $offset, 'page' => $page] = $pagination;
        $order = KundenSuche::order($filters['sort']);
        $limit = $classic ? '' : " LIMIT $size OFFSET $offset";

        // This directory also includes customers without a course or payment record.
        $sql = "SELECT k.kndId, k.kundenNummer, k.anrede, k.vorname, k.name, k.geburtsdatum,
                       k.strasse, k.strNr, k.plz, k.stadt, k.telefon, k.handy, k.email,
                       pm.payment_name AS payment, pm.logo_file AS paymentLogo
                FROM kunden k
                LEFT JOIN payment_data pd ON pd.kndId = k.kndId
                LEFT JOIN payment_methods pm ON pm.payment_id = pd.payment_id
                $where ORDER BY $order$limit";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $switchQuery = http_build_query($filters + [
            'view' => $classic ? 'modern' : 'classic',
            'size' => $size,
            'page' => $page,
        ]);
        if ($classic) {
            include BASIS_DIR . '/Templates/KundeBearbeiten/KundeBearbeitenListe.tmpl.php';
            return;
        }

        foreach ($clients as $index => $client) {
            $clients[$index]['paymentLogo'] = KundenSuche::paymentLogo($client['paymentLogo']);
        }
        $vars = compact('clients', 'filters', 'total', 'switchQuery') + $pagination;
        $vars['pageName'] = 'Kunden bearbeiten';
        $vars['filterCount'] = count(array_diff_key($filters, ['sort' => true, 'q' => true]));
        $template = $partial ? 'Ergebnisse.twig' : 'Liste.twig';
        (new \Viewer\Viewer())->display('KundeBearbeiten/' . $template, $vars);
    }

    public function showKundeById($kndId)
    {

        $dbh = \MVC\DBFactory::getDBH();
        if(!$dbh)
        {
            return FALSE;
        }

        header('Cache-Control: private, no-store');
        $classic = KundenAnsicht::isClassic('kundeBearbeitenById');
        if (isset($_POST['referralSearch'])) {
            $filters = KundenSuche::filters($_POST);
            [$conditions, $params] = KundenSuche::nameConditions($filters);
            $conditions[] = 'k.kndId <> ?';
            $params[] = $kndId;
            $search = $dbh->prepare('SELECT k.kndId, k.kundenNummer, k.vorname, k.name, k.strasse, k.strNr, k.plz, k.stadt
                FROM kunden k WHERE ' . implode(' AND ', $conditions) . ' ORDER BY k.name, k.vorname LIMIT 51');
            $search->execute($params);
            header('Content-Type: application/json');
            echo json_encode($search->fetchAll(PDO::FETCH_ASSOC));
            return;
        }

        $meldung = ['status' => 'ok', 'message' => ""];

        if(!empty($_POST['updateItemTable_Form_Name']))
        {
            $itemName = trim($_POST['updateItemTable_Form_Name']);
            $itemName = preg_replace("/\s+/", " ", $itemName);
        }

        if(isset($_POST['updateItemTable_Form_Value']))
        {
            $itemValue = trim($_POST['updateItemTable_Form_Value']);
            $itemValue = preg_replace("/\s+/", " ", $itemValue);
        }

        if(isset($itemName) AND isset($itemValue))
        {
            $updateStatus = self::updateItemInDB($kndId,$itemName,$itemValue);

            if (isset($_POST['profileUpdate'])) {
                header('Content-Type: application/json');
                $result = ['status' => $updateStatus['status']];
                if ($result['status'] === 'duplicate') {
                    $result['duplicateId'] = $updateStatus['duplicateData']['kndId'];
                    $result['message'] = 'Diese Kundendaten sind bereits vorhanden.';
                } else {
                    $result['message'] = strip_tags($updateStatus['message']);
                }
                echo json_encode($result);
                return;
            }

            if ($updateStatus['status'] === 'duplicate') {

                $meldung['status'] = 'error';
                $meldung['message'] = "Update ist nicht möglich: wir haben einen Kunden mit den Daten gefunden.<br>".
                "Check '$itemName' = '$itemValue' bei ".
                "<a href='/admin/kundeBearbeitenById/{$updateStatus['duplicateData']['kndId']}' target='_blank'>".
                "Kunden-Nummer = {$updateStatus['duplicateData']['kundenNummer']} ".
                "{$updateStatus['duplicateData']['vorname']} {$updateStatus['duplicateData']['name']}".
                "</a>";
            }
            elseif (!empty($updateStatus['message'])) {
                $meldung['status'] = $updateStatus['status'];
                $meldung['message'] = $updateStatus['message'];
            }
        }

        $q = "SELECT k.*"
                .", pd.zdId, pd.kontoinhaber, pd.zdStrasse, pd.zdHausnummer, pd.zdPlz, pd.zdOrt, pd.bankName, pd.iban, pd.bic, pd.payment_id"
                .", pm.payment_name, pm.logo_file, GROUP_CONCAT(m.anrede,' ',m.vorname,' ',m.name) as mitarbeiter, GROUP_CONCAT(empf.vorname,' ', empf.name) as empfohlenDurch"
                ." FROM kunden as k"
                ." LEFT JOIN payment_data as pd USING(kndId)"
                ." LEFT JOIN payment_methods as pm USING(payment_id)"
                ." LEFT JOIN mitarbeiter as m ON k.erstelltVom = m.mtId"
                ." LEFT JOIN kunden as empf ON empf.kndId=k.empfohlenId"
                ." WHERE k.kndId=:kndId GROUP BY k.kndId";

        // get max kundenNummer
        $qMaxKndId = "SELECT kundenNummer FROM kunden ORDER BY CONVERT (kundenNummer, UNSIGNED) DESC LIMIT 1";

        try
        {
            $sth = $dbh->prepare($q);
            $sth->execute(array(":kndId" => $kndId));
            $res = $sth->fetch(PDO::FETCH_ASSOC, 1);

            $sthMaxKndId = $dbh->query($qMaxKndId);
            $resMaxKndId = $sthMaxKndId->fetch(PDO::FETCH_ASSOC);
        } catch (\PDOException $ex) {
            http_response_code(500);
            echo 'Kundendaten konnten nicht geladen werden.';
            return;
        }
        if (!$res) {
            http_response_code(404);
            echo 'Kunde nicht gefunden.';
            return;
        }
        //set Geburtsdatum to string format
        $res['geburtsdatum']	= Fltr::sqlDateToStr($res['geburtsdatum']);
        $res['printZahlungsArt']= Fltr::printZahlungsArt($res['payment_id']);

        $vars['pageName'] = "Kunde bearbeiten";
        $vars['client']		= $res;
        $vars['meldung']	= $meldung;
        $vars['requestUri']	= $_SERVER['REQUEST_URI'];

        $vars['maxKundenNummer'] = $resMaxKndId['kundenNummer'];
        if (!$classic) {
            $vars['client']['payment'] = $res['payment_name'];
            $vars['client']['paymentLogo'] = KundenSuche::paymentLogo($res['logo_file']);
            $vars['paymentMethods'] = PaymentApi::getSelectorData();
            $vars['comments'] = CmntTlsHtml::getComments($kndId);
            $vars['seasons'] = $dbh->query('SELECT season_id, season_name, date_start, date_end, is_active
                FROM seasons ORDER BY date_start DESC')->fetchAll(PDO::FETCH_ASSOC);
            $season = null;
            foreach ($vars['seasons'] as $entry) {
                if (isset($_GET['season']) ? $_GET['season'] === (string)$entry['season_id'] : $entry['is_active']) {
                    $season = $entry['season_id'];
                    break;
                }
            }
            $vars['season'] = $season;
            $vars['lessons'] = ClientsCourses::getCoursesData($kndId, $season);
            (new \Viewer\Viewer())->display('KundeBearbeiten/Profil.twig', $vars);
            return;
        }

        $vars['kursSelector']			= KurSel::getKursSelector("kurId", 'k_kurId', "10", "/admin/ajaxKursSelectorUpdate", 1);
        $vars['empfohlenDurchSelector']	= Empf::setButton("empfohlenId", 1);
        $vars['newCommentsForm']		= CmntTlsHtml::newCommentsForm($kndId);
        $vars['comments']				= CmntTlsHtml::showComments($kndId);
        $vars['commentsJs']				= CmntTlsHtml::newCommentsJsFnct($kndId);
        $vars['changeCourseSelector']	= KurSel::getKursSelector("newKurId", "changeKurs_newKurId",  "10", "/admin/ajaxKursSelectorUpdate", 1);

        $vars['clientsCourseModule']	= ClientsCourses::getCourseModule($kndId, 1);

        $bezahlMethoden					= PaymentApi::getSelectorData();
        $vars['zahlenMitSelector']		= TmplTls::printMaterializeSelector($bezahlMethoden, "updateBankDates_Form_Value", "zahlenMit", "", "", 0);

        $viewer = new \Viewer\Viewer();
        $viewer->display('/KundeBearbeiten/KundeBearbeitenById.twig', $vars);
        return;
    }

    /**
     * @return array ['status' => <ok/error/duplicate>, 'message' => 'string', ('duplicateData' => <array>)]
     */
    private function updateItemInDB($kId, $itemName, $itemVal): array
    {

        if(!$kId)
        {
            return ['status' => 'ok', 'message' => "Es wurde keine kunden ID übermittelt."];
        }
        /*
        if(!$itemVal)
        {
            return "Es wurde keine kunden items Value übermittelt.";
        }
        */
        // $in für $itemName
        $in = "";

        $itemVal = trim($itemVal);

        // remove item description from the item name like "Kunden-Nummer\r\r\n(zuletzt:+'1457')"
        $itemName = trim(explode(' ', $itemName)[0]);

        $errorMsg = "";

        switch ($itemName)
        {
            case 'Kunden-Nummer':
                $in = "kundenNummer";

                if(empty($itemVal))
                {
                    $itemVal = NULL;
                }
                elseif( Fltr::isWordsAndNumbers($itemVal) )
                {

                }
                else
                {
                    $errorMsg = "Bei Kundennummer sind nur die Ziffern und Buchstaben erlaubt.";
                }
                break;

                break;
            case "Anrede":
                $in = "anrede";

                if(Fltr::isRowString($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Ziffern bei Anrede sind unzulässig.";
                }
                break;

            case "Vorname":
                $in = "vorname";

                if(Fltr::isRowString($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Beim Vornamen sind nur die Buchstaben erlaubt (klein und gross).";
                }
                break;

            case 'Name':
                $in = "name";

                if(Fltr::isRowString($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Beim Namen sind nur die Buchstaben erlaubt (klein und gross).";
                }
                break;

            case "Geburtsdatum":
                $in = "geburtsdatum";
                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isDate($itemVal))
                {
                    $itemVal = Fltr::strToSqlDate($itemVal);
                }
                else
                {
                    $errorMsg = "Geburtsdatum ist falsch eingegeben.<br>";
                }
                break;

            case 'Telefon':
                $in = "telefon";
                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isTelefone($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Telefon ist falsch eingegeben. Beispiel: +49 211 123 456 789.";
                }
                break;

            case 'Handy':
                $in = "handy";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isTelefone($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Handy ist falsch eingegeben. Beispiel: +49 151 123 456 789.";
                }
                break;

            case 'Email':
                $in = "email";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isEmail($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Email ist falsch eingegeben.<br>";
                }
                break;

            case 'Strasse':
                $in = "strasse";

                $itemVal = trim($itemVal);

                if(Fltr::isStrasse($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Beim Strassennamen sind keine Ziffern erlaubt. Bspl.: Musterstr. Allee.";
                }
                break;

            case 'Haus':
                $in = "strNr";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isHausNr($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Beim Hausnummer sind nur Ziffern und Buchstaben erlaubt. Bspl.: 123a.<br>";
                }
                break;

            case 'Stadt':
                $in = "stadt";

                if(Fltr::isRowString($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Bei der Stadt sind nur die Buchstaben erlaubt. Bspl.: Düsseldorf.<br>";
                }
                break;

            case 'PLZ':
                $in = "plz";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isPlz($itemVal))
                {

                }
                else
                {
                    $errorMsg = "PLZ besteht aus genau 5 ziffern. Bspl.: 40210.<br>";
                }
                break;

            case 'Geburtsland':
                $in = "geburtsland";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isRowString($itemVal))
                {

                }
                else
                {
                    $errorMsg = "Bei dem Geburtsland sind nur die Buchstaben erlaubt. Bspl.: Finland.<br>";
                }
                break;

            case 'Muttersprache':
                $in = "muttersprache";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isText($itemVal))
                {

                }
                elseif(empty($itemVal))
                {
                    $itemVal = "";
                }
                else
                {
                    $errorMsg = "Bei der Muttersprache sind nur die Buchstaben erlaubt. Bspl.: Nahua.<br>";
                }
                break;

            case 'istFotoErlaubt':
                $in = "istFotoErlaubt";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isRowString($itemVal))
                {
                    $itemVal = $itemVal === 'ja' ? 1 : 0;
                }
                else
                {
                    $errorMsg = "Bei der istFotoErlaubt sind nur die Buchstaben erlaubt. Bspl.: Nein.<br>";
                }
                break;

            case 'istDatenschutzAkzeptiert':
                $in = "istDatenschutzAkzeptiert";

                $itemVal = str_replace(" ", "", $itemVal);
                if(Fltr::isRowString($itemVal))
                {
                    $itemVal = $itemVal === 'ja' ? 1 : 0;
                }
                else
                {
                    $errorMsg = "Bei der istDatenschutzAkzeptiert sind nur die Buchstaben erlaubt. Bspl.: Nein.<br>";
                }
                break;

            case 'empfohlenId':
                $in = "empfohlenId";

                $itemVal = str_replace(" ", "", $itemVal);
                if( Fltr::isInt($itemVal) )
                {

                }
                elseif(empty($itemVal))
                {
                    $itemVal = "";
                }
                else
                {
                    $errorMsg = "Beim 'Empfohlen durch' sind nur die Ziffern erlaubt. Bspl.: 159.<br>";
                }
                break;

            default :
                $errorMsg = "kein passendes Item gefunden." . "<br>itemName=$itemName<br>itemValue=$itemVal";
                break;
        }

        if ($errorMsg) {
            return ['status' => 'error', 'message' => $errorMsg];
        }

        // check duplicates
        $duplicate = $this->checkDuplicateAddresses($kId, $in, $itemVal);

        if ($duplicate) {
            return ['status' => 'duplicate', 'duplicateData' => $duplicate];
        }

        $q = "UPDATE kunden SET $in = :itemVal WHERE kndId = :kndId";


        $dbh = \MVC\DBFactory::getDBH();
        if(!$dbh)
        {
            return ['status' => 'error', 'message' => "kein DBH"];
        }

        try
        {
            $sth = $dbh->prepare($q);
            $res = $sth->execute(array(":itemVal" => $itemVal, ":kndId" => $kId));

        } catch (\PDOException $ex) {
            return ['status' => 'error', 'message' => "Fehler beim Update."];
        }

        $report = ($res>0) ?
            ['status' => 'ok', 'message' => "$itemName wurde erfolgreich geändert."]:
            ['status' => 'error', 'message' => "$itemName konnte nicht geändert werden. Wahrscheinlich, Fehler im Datenbank."];

        return $report;

    }

    /**
     * check if we already have the address in DB.
     * @return array with matched addresses.
     */
    private function checkDuplicateAddresses($kId, $itemName, $itemVal): array
    {
        $qClient = "SELECT *
        FROM kunden
        WHERE kndId=:kndId";
        $dbh = \MVC\DBFactory::getDBH();

        try {
            $sth = $dbh->prepare($qClient);
            $sth->execute([":kndId" => $kId]);
            $resClient = $sth->fetch(PDO::FETCH_ASSOC, 1);
        } catch (Exception $ex) {
            print $ex;
            return ['status' => 'error' , 'message' => "Fehler beim Update: find client data."];
        }

        if (empty($resClient)) {
            return [];
        }

        $qCheck = "SELECT *
        FROM kunden
        WHERE anrede=:anrede
        AND vorname=:vorname
        AND name=:name
        AND geburtsdatum=:geburtsdatum
        AND strasse=:strasse
        AND strNr=:strNr
        AND stadt=:stadt
        AND plz=:plz
        AND kndId != :kndId";

        // insert new item to current data
        $resClient[$itemName] = $itemVal;

        try {
            $sth = $dbh->prepare($qCheck);
            $sth->execute([
                ':anrede'       => $resClient['anrede'],
                ':vorname'      => $resClient['vorname'],
                ':name'         => $resClient['name'],
                ':geburtsdatum' => $resClient['geburtsdatum'],
                ':strasse'      => $resClient['strasse'],
                ':strNr'        => $resClient['strNr'],
                ':stadt'        => $resClient['stadt'],
                ':plz'          => $resClient['plz'],
                ':kndId'        => $kId,
            ]);

            $resCheck = $sth->fetch(PDO::FETCH_ASSOC, 1);

        } catch (Exception $ex) {
            print $ex;
            return [];
        }

        if (!$resCheck) {
            $resCheck = [];
        }

        return $resCheck;
    }
}
