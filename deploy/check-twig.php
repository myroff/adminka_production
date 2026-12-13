<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$loader = require $root . '/Vendor/autoload.php';
$loader->addPsr4('', $root . '/BLogic');
$templates = $root . '/TemplatesTwig';
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($templates));
Viewer\TwigExtension\ExtensionLoader::loadExtensions($twig);

// Only the existing versions of these two unused templates may fail.
// A change to either file immediately makes compilation mandatory.
$legacy = [
    'Kunde/KundeBezahlenById.twig' => '6219d01c3394000fe6e76aa95cf5288d115921769515e89ee328f71611067fe9',
    'Stundenplan/stundenPlanTabelleFull.old.twig' => '0c1b18e4d4ae4cb7092e779c08707031a08e5d06fdbd00b73ee1edc8a973e935',
];
$warnings = 0;
$count = 0;
$errors = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($templates)) as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'twig') {
        continue;
    }
    $name = substr($file->getPathname(), strlen($templates) + 1);
    try {
        $twig->compileSource($twig->getLoader()->getSourceContext($name));
        ++$count;
    } catch (Twig\Error\Error $error) {
        if (($legacy[$name] ?? '') === hash_file('sha256', $file->getPathname())) {
            printf("::warning file=TemplatesTwig/%s::Unused legacy template fails compilation.\n", $name);
            ++$warnings;
            continue;
        }
        fwrite(STDERR, $name . ': ' . $error->getMessage() . PHP_EOL);
        ++$errors;
    }
}
printf("Twig: %d compiled, %d known warnings, %d failed\n", $count, $warnings, $errors);
exit($count > 0 && !$errors ? 0 : 1);
