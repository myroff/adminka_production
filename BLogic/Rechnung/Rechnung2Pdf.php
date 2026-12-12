<?php
namespace Rechnung;

use MVC\DBFactory;
use PDO;
use Tools\Filter;

class Rechnung2Pdf
{
    public function download()
    {
        $rnId = filter_var($_POST['rnId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$rnId) {
            http_response_code(400);
            echo 'Ungültige Rechnungsnummer.';
            return;
        }

        ob_start();
        try {
            $relativePath = self::saveRechnungToPdf($rnId);
        } catch (\Throwable $error) {
            error_log('Quittung ' . $rnId . ': ' . $error->getMessage());
            $relativePath = false;
        } finally {
            ob_end_clean();
        }

        if (!$relativePath) {
            http_response_code(500);
            echo 'PDF konnte nicht erstellt werden. Bitte versuchen Sie es unter Rechnungen erneut.';
            return;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Quittung-' . $rnId . '.pdf"');
        readfile(BASIS_RECHNUNG_DIR . $relativePath);
    }

    public static function saveRechnungToPdf($rnNr)
    {
        $dbh = DBFactory::getDBH();
        $statement = $dbh->prepare("SELECT r.*, k.kundenNummer, k.anrede, k.vorname, k.name,
            k.strasse, k.strNr, k.plz, k.stadt
            FROM rechnungen AS r LEFT JOIN kunden AS k USING(kndId) WHERE r.rnId = ?");
        $statement->execute([$rnNr]);
        $rn = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$rn) {
            return false;
        }
        if ($rn['rnPdfUrl']) {
            $saved = realpath(BASIS_RECHNUNG_DIR . $rn['rnPdfUrl']);
            if ($saved && strpos($saved, realpath(BASIS_RECHNUNG_DIR) . '/') === 0
                && is_file($saved) && strtolower(pathinfo($saved, PATHINFO_EXTENSION)) === 'pdf') {
                return $rn['rnPdfUrl'];
            }
        }

        $statement = $dbh->prepare("SELECT s.season_name, r.rndBetrag, k.kurName
            FROM rechnungsdaten AS r LEFT JOIN kurse AS k USING(kurId)
            LEFT JOIN seasons AS s USING(season_id) WHERE rnId = ? ORDER BY r.rndId");
        $statement->execute([$rnNr]);
        $rd = $statement->fetchAll(PDO::FETCH_ASSOC);
        $statement = $dbh->prepare("SELECT anrede, name FROM mitarbeiter WHERE mtId = ?");
        $statement->execute([$rn['mtId']]);
        $mt = $statement->fetch(PDO::FETCH_ASSOC) ?: ['anrede' => '', 'name' => ''];

        $customer = str_replace(['/', '\\'], '-', $rn['name'] . '.' . $rn['vorname'] . '.' . $rn['kundenNummer']);
        $directory = BASIS_RECHNUNG_DIR . $customer;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return false;
        }
        $file = $customer . '[' . $rn['rnId'] . '][' . Filter::sqlDateToMonatYear($rn['rnMonat'])
            . '][' . date('d.m.Y[H_i_s]', strtotime($rn['rnErstelltAm'])) . '].pdf';
        $relativePath = '/' . $customer . '/' . $file;

        ob_start();
        try {
            include BASIS_DIR . '/Templates/Formulare/Rechnung2Pdf.01.tmpl.php';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        require_once BASIS_DIR . '/BLogic/mpdf/mpdf.php';
        $pdf = new \mPDF('utf-8', 'A4', '', '', 0, 0, 0, 0, 0, 0);
        $pdf->SetDisplayMode('fullpage');
        $pdf->WriteHTML($html);
        $contents = $pdf->Output('', 'S');
        if (strncmp($contents, '%PDF-', 5) !== 0) {
            return false;
        }

        $temporary = tempnam($directory, 'pdf-');
        if ($temporary === false) {
            return false;
        }
        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents)
                || !rename($temporary, $directory . '/' . $file)) {
                return false;
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
        $dbh->prepare("UPDATE rechnungen SET rnPdfUrl = ? WHERE rnId = ?")->execute([$relativePath, $rnNr]);
        return $relativePath;
    }
}
