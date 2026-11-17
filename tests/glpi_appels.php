<?php
/**
 * Confronte les appels d'un plugin au code réel d'un GLPI (sans base de données).
 *
 * Usage : php tests/glpi_appels.php <dossier GLPI> [dossier du plugin] [préfixe des classes du plugin]
 *
 * Relève dans chaque fichier PHP du plugin : classes citées (new, extends, ::),
 * méthodes et constantes statiques, fonctions globales, méthodes d'instance. Puis
 * vérifie par réflexion que chacune existe dans ce GLPI, et signale celles qui y
 * sont marquées dépréciées.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!isset($argv[1])) {
    fwrite(STDERR, "Usage : php tests/glpi_appels.php <dossier GLPI> [dossier du plugin]\n");
    exit(2);
}
[$glpi, $plugin] = [rtrim($argv[1], '/\\'), rtrim((string) realpath($argv[2] ?? dirname(__DIR__)), '/\\')];
$prefix = $argv[3] ?? 'PluginGlpisyncCalendar';

chdir($glpi);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require "$glpi/vendor/autoload.php";

$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $path = str_replace('\\', '/', $f->getPathname());
    if (str_ends_with($path, '.php') && !str_contains($path, '/.git') && !str_contains($path, '/vendor/') && !str_contains($path, '/tests/')) {
        $files[] = $path;
    }
}
sort($files);

$name_tokens = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
$static = [];    // "Classe::membre" => [type, lieux]
$classes = [];   // classe => lieux
$functions = []; // fonction => lieux
$instance = [];  // "->methode" => lieux

$own_functions = [];
foreach ($files as $file) {
    foreach (token_get_all(file_get_contents($file)) as $i => $t) {
        // (premier passage : fonctions déclarées par le plugin)
    }
    if (preg_match_all('/^\s*function\s+(\w+)\s*\(/m', file_get_contents($file), $m)) {
        foreach ($m[1] as $fn) {
            $own_functions[strtolower($fn)] = true;
        }
    }
}

foreach ($files as $file) {
    $short = substr($file, strlen(str_replace('\\', '/', $plugin)) + 1);
    $tokens = array_values(array_filter(
        token_get_all(file_get_contents($file)),
        static fn ($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
    ));
    $imports = [];
    if (preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+(\w+))?\s*;/m', file_get_contents($file), $um, PREG_SET_ORDER)) {
        foreach ($um as $u) {
            $parts = explode('\\', $u[1]);
            $imports[strtolower($u[2] ?? end($parts))] = $u[1];
        }
    }
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        if (!is_array($t)) {
            continue;
        }
        $where = $short . ':' . $t[2];
        $prev = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;
        $prev_id = is_array($prev) ? $prev[0] : $prev;
        $next_id = is_array($next) ? $next[0] : $next;

        if (in_array($t[0], $name_tokens, true)) {
            $name = ltrim($t[1], '\\');
            if ($prev_id === T_USE || $prev_id === T_NAMESPACE) {
                continue;
            }
            $name = $imports[strtolower($name)] ?? $name;
            $lower = strtolower($name);
            if (in_array($lower, ['self', 'static', 'parent', 'true', 'false', 'null'], true)) {
                continue;
            }
            if ($next_id === T_DOUBLE_COLON) {
                $member = $tokens[$i + 2] ?? null;
                $after = $tokens[$i + 3] ?? null;
                if (is_array($member)) {
                    if ($member[0] === T_CLASS) {
                        $classes[$name][] = $where;
                    } elseif ($member[0] === T_VARIABLE) {
                        $static[$name . '::' . $member[1]] = ['propriete', array_merge($static[$name . '::' . $member[1]][1] ?? [], [$where])];
                    } else {
                        $kind = $after === '(' ? 'methode' : 'constante';
                        $key = $name . '::' . $member[1];
                        $static[$key] = [$kind, array_merge($static[$key][1] ?? [], [$where])];
                    }
                }
                continue;
            }
            if (in_array($prev_id, [T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF], true) || $prev_id === ',' && false) {
                $classes[$name][] = $where;
                continue;
            }
            if ($next_id === '(' && !in_array($prev_id, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
                $functions[$name][] = $where;
                continue;
            }
            // Type d'un paramètre, d'un retour ou d'un catch : Nom suivi d'une variable, ou précédé de « : » / « ( » / « | » / « ? ».
            if ($next_id === T_VARIABLE || ($prev_id === ':' && $next_id === '{') || in_array($prev_id, [T_CATCH], true)) {
                if (!in_array($lower, ['int', 'string', 'bool', 'array', 'float', 'void', 'mixed', 'callable', 'iterable', 'object', 'never'], true)) {
                    $classes[$name][] = $where;
                }
            }
        }
        if (in_array($t[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) && is_array($next) && $next[0] === T_STRING) {
            $after = $tokens[$i + 2] ?? null;
            if ($after === '(') {
                $holder = is_array($prev) && $prev[0] === T_VARIABLE ? $prev[1] : '(expr)';
                $instance[$holder . '->' . $next[1]][] = $where;
            }
        }
    }
}

$is_own = static fn (string $c): bool => stripos($c, $prefix) === 0;
$problems = 0;
$report = static function (string $level, string $what, array $where) use (&$problems): void {
    if ($level === 'ABSENT') {
        $problems++;
    }
    printf("%-9s %s   [%s]\n", $level, $what, implode(', ', array_slice(array_unique($where), 0, 4)));
};
$exists = static fn (string $c): bool => class_exists($c) || interface_exists($c) || trait_exists($c) || enum_exists($c);
$deprecated = static function (?string $doc): bool {
    return $doc !== null && $doc !== false && str_contains((string) $doc, '@deprecated');
};

echo "== Classes de GLPI citées\n";
ksort($classes);
foreach ($classes as $class => $where) {
    if ($is_own($class)) {
        continue;
    }
    if (!$exists($class)) {
        $report('ABSENT', "classe $class", $where);
    } elseif ($deprecated((new ReflectionClass($class))->getDocComment())) {
        $report('DEPRECIE', "classe $class", $where);
    } else {
        $report('ok', "classe $class", $where);
    }
}

echo "\n== Membres statiques\n";
ksort($static);
foreach ($static as $key => [$kind, $where]) {
    [$class, $member] = explode('::', $key, 2);
    if ($is_own($class)) {
        continue;
    }
    if (!$exists($class)) {
        // Classe d'un autre plugin (RP…) : facultative, l'appel doit être protégé par class_exists().
        $report(str_starts_with($class, 'Plugin') ? 'facultatif' : 'ABSENT', "$key (classe absente de ce GLPI)", $where);
        continue;
    }
    $r = new ReflectionClass($class);
    if ($kind === 'methode') {
        if (!$r->hasMethod($member)) {
            $report('ABSENT', "$key()", $where);
        } else {
            $m = $r->getMethod($member);
            $sig = implode(', ', array_map(static fn ($p) => ($p->getType() ? $p->getType() . ' ' : '') . '$' . $p->getName() . ($p->isOptional() ? '?' : ''), $m->getParameters()));
            $report($deprecated($m->getDocComment()) ? 'DEPRECIE' : 'ok', "$key($sig)" . ($m->isStatic() ? '' : ' [non statique]'), $where);
        }
    } elseif ($kind === 'constante') {
        $report($r->hasConstant($member) ? 'ok' : 'ABSENT', "$key", $where);
    } else {
        $report($r->hasProperty(ltrim($member, '$')) ? 'ok' : 'ABSENT', "$key", $where);
    }
}

echo "\n== Fonctions globales\n";
ksort($functions);
foreach ($functions as $fn => $where) {
    if (isset($own_functions[strtolower($fn)])) {
        continue;
    }
    if (!function_exists($fn)) {
        $report('ABSENT', "fonction $fn()", $where);
        continue;
    }
    $r = new ReflectionFunction($fn);
    if ($r->isInternal()) {
        continue;
    }
    $sig = implode(', ', array_map(static fn ($p) => ($p->getType() ? $p->getType() . ' ' : '') . '$' . $p->getName() . ($p->isOptional() ? '?' : ''), $r->getParameters()));
    $report($deprecated($r->getDocComment()) ? 'DEPRECIE' : 'ok', "fonction $fn($sig)", $where);
}

echo "\n== Méthodes d'instance sur des objets de GLPI\n";
$known = [
    '$DB' => 'DBmysql', '$mailer' => 'GLPIMailer', '$task' => 'CronTask', '$migration' => 'Migration',
    '$item' => 'CommonDBTM', '$planning' => 'PlanningExternalEvent', '$fresh' => 'CommonDBTM', '$ticket' => 'Ticket',
    '$entity' => 'Entity', '$user' => 'User', '$email' => 'Symfony\Component\Mime\Email',
    '$headers' => 'Symfony\Component\Mime\Header\Headers',
];
$signature = static fn (ReflectionFunctionAbstract $m): string => implode(', ', array_map(
    static fn ($p) => ($p->getType() ? $p->getType() . ' ' : '') . '$' . $p->getName() . ($p->isOptional() ? '?' : ''),
    $m->getParameters()
)) ;
foreach ($instance as $call => $where) {
    [$holder, $method] = explode('->', $call, 2);
    if (!isset($known[$holder])) {
        continue;
    }
    $r = new ReflectionClass($known[$holder]);
    if (!$r->hasMethod($method)) {
        $report('ABSENT', $known[$holder] . "->$method()", $where);
    } else {
        $m = $r->getMethod($method);
        $report(
            $deprecated($m->getDocComment()) ? 'DEPRECIE' : 'ok',
            $known[$holder] . "->$method(" . $signature($m) . ')' . ($m->hasReturnType() ? ' : ' . $m->getReturnType() : ''),
            $where
        );
    }
    unset($instance[$call]);
}
foreach ([['GLPIKey', 'decrypt'], ['ProfileRight', 'deleteByCriteria']] as [$c, $mth]) {
    $report((new ReflectionClass($c))->hasMethod($mth) ? 'ok' : 'ABSENT', "$c->$mth()", ['(expr)']);
}

echo "\n== Autres méthodes d'instance (objets du plugin ou de PHP)\n";
$instance = array_filter($instance, static fn ($k) => !str_starts_with($k, '$this->'), ARRAY_FILTER_USE_KEY);
ksort($instance);
foreach ($instance as $call => $where) {
    printf("          %s   [%s]\n", $call, implode(', ', array_slice(array_unique($where), 0, 3)));
}

echo "\n$problems élément(s) absent(s) de ce GLPI.\n";
exit($problems === 0 ? 0 : 1);
