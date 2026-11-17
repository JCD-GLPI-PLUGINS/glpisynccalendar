<?php
/**
 * Charge toutes les classes d'un plugin contre le code réel d'un GLPI, sans base :
 * une signature incompatible avec celle de GLPI est une erreur fatale au chargement.
 * Usage : php tests/glpi_classes.php <dossier GLPI> [dossier du plugin]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!isset($argv[1])) {
    fwrite(STDERR, "Usage : php tests/glpi_classes.php <dossier GLPI> [dossier du plugin]\n");
    exit(2);
}
[$glpi, $plugin] = [rtrim($argv[1], "/\\"), rtrim((string) realpath($argv[2] ?? dirname(__DIR__)), "/\\")];
chdir($glpi);
$problems = 0;
set_error_handler(static function (int $no, string $msg, string $f, int $l) use (&$problems): bool {
    $deprecation = in_array($no, [E_DEPRECATED, E_USER_DEPRECATED], true);
    if (!$deprecation) {
        $problems++;
    }
    echo ($deprecation ? 'dépréciation' : 'ERREUR PHP') . " : $msg ($f:$l)\n";
    return true;
});
require "$glpi/vendor/autoload.php";
defined('GLPI_ROOT') || define('GLPI_ROOT', $glpi);
$before = get_declared_classes();
require "$plugin/setup.php";
$new = array_values(array_filter(array_diff(get_declared_classes(), $before), static fn ($c) => stripos($c, 'Plugin') === 0));
sort($new);
echo 'GLPI ' . GLPI_VERSION . ' : ' . count($new) . " classe(s) du plugin chargée(s)\n";
$sig = static fn ($x) => implode(', ', array_map(
    static fn ($p) => ($p->getType() ? $p->getType() . ' ' : '') . '$' . $p->getName(),
    $x->getParameters()
)) . ($x->hasReturnType() ? ' : ' . $x->getReturnType() : '');
foreach ($new as $class) {
    $r = new ReflectionClass($class);
    $parent = $r->getParentClass();
    if ($parent === false || stripos($parent->getName(), 'Plugin') === 0) {
        continue;
    }
    echo "  $class extends {$parent->getName()}\n";
    foreach ($r->getMethods() as $m) {
        if ($m->getDeclaringClass()->getName() !== $class || !$parent->hasMethod($m->getName())) {
            continue;
        }
        echo "     redéfinit {$m->getName()}(" . $sig($m) . ")   — GLPI : (" . $sig($parent->getMethod($m->getName())) . ")\n";
    }
    foreach ($r->getProperties() as $p) {
        if ($p->getDeclaringClass()->getName() === $class && $parent->hasProperty($p->getName())) {
            echo "     redéfinit la propriété \${$p->getName()}\n";
        }
    }
}
echo 'plugin_version : ' . json_encode(plugin_version_glpisynccalendar()['requirements']) . "\n";
exit($problems === 0 && count($new) > 0 ? 0 : 1);
