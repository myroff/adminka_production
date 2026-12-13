<?php
$escape = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$fields = ['vorname' => 'Vorname', 'name' => 'Name', 'q' => 'Name oder Kundennummer', 'plz' => 'PLZ', 'stadt' => 'Stadt'];
$columns = [
    'kundenNummer' => 'Knd.-Nr.', 'anrede' => 'Anrede', 'vorname' => 'Vorname', 'name' => 'Name',
    'geburtsdatum' => 'Geburtsdatum', 'strasse' => 'Strasse', 'strNr' => 'Haus', 'plz' => 'PLZ',
    'stadt' => 'Stadt', 'telefon' => 'Telefon', 'handy' => 'Handy', 'email' => 'Email',
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <title>SWIFF: Kunden bearbeiten</title>
    <meta charset="utf-8">
    <link rel="stylesheet" href="<?= PUBLIC_URL ?>/css/style.css" media="screen">
    <style>
        #horizontalMenu { position: sticky; display: flow-root; }
        #mainContent { margin-top: 20px; }
        #searchPanel form { display: flex; flex-wrap: wrap; align-items: end; gap: 8px; margin-block: 15px; }
        #resultsDiv { overflow-x: auto; }
        #kundenResTbl { white-space: nowrap; }
    </style>
</head>
<body>
    <div id="horizontalMenu"><?php \TemplateTools\Menu::adminMenu(); ?></div>
    <div id="mainContent">
        <div id="searchPanel">
            <a href="?<?= $escape($switchQuery) ?>" style="float:right">Neue Ansicht</a>
            <strong>Kunden bearbeiten · Klassische Ansicht (<?= $total ?>)</strong>
            <form method="get" action="<?= BASIS_URL ?>/admin/kundenBearbeitenListe">
                <input type="hidden" name="view" value="classic">
                <input type="hidden" name="sort" value="<?= $escape($filters['sort']) ?>">
                <input type="hidden" name="size" value="<?= $size ?>">
                <?php foreach ($fields as $key => $label): ?>
                    <label><?= $label ?><br>
                        <input type="text" name="<?= $key ?>" value="<?= $escape($filters[$key] ?? '') ?>">
                    </label>
                <?php endforeach; ?>
                <button type="submit">Suchen</button>
                <a href="<?= BASIS_URL ?>/admin/kundenBearbeitenListe">Zurücksetzen</a>
            </form>
        </div>
        <div id="resultsDiv">
            <table id="kundenResTbl">
                <thead>
                    <tr>
                        <th>Bearbeiten</th>
                        <?php foreach ($columns as $label): ?><th><?= $label ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clients as $client): ?>
                        <tr>
                            <td><a href="<?= BASIS_URL ?>/admin/kundeBearbeitenById/<?= (int) $client['kndId'] ?>">Bearbeiten</a></td>
                            <?php foreach ($columns as $key => $label): ?>
                                <td><?= $escape($client[$key]) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$clients): ?>
                        <tr><td colspan="13">Nach Ihrer Anfrage wurden keine Daten gefunden.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
