<?php
/* Avis laissés directement sur le site.
   GET  avis.php         : avis publiés (JSON)
   POST avis.php (JSON)  : nouvel avis, gardé en attente, puis e-mail à la maison
   GET  avis.php?cle=…   : page privée de gestion (le lien arrive dans l'e-mail)
   Rien n'est publié sans relecture. Les données restent hors du dossier public. */
const DESTINATAIRE = 'info@berbernomadtrekking.com';
const SITE = 'https://berbernomadtrekking.com';
const SEJOURS = ['treks' => 'Un trek', 'desert' => 'Le désert', 'maison' => "La maison d'hôtes"];

function dossier() {
    foreach ([dirname(__DIR__) . '/avis-donnees', __DIR__ . '/avis-donnees'] as $d) {
        if (is_dir($d) || @mkdir($d, 0700)) {
            if (!is_writable($d)) continue;
            if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n");
            return $d;
        }
    }
    throw new RuntimeException('stockage');
}

/* Ouvre le fichier sous verrou ; $f reçoit les données et renvoie true pour enregistrer. */
function donnees(callable $f) {
    $h = fopen(dossier() . '/avis.json', 'c+');
    if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('verrou');
    try {
        $brut = stream_get_contents($h);
        $d = $brut === '' ? ['cle' => bin2hex(random_bytes(24)), 'avis' => [], 'envois' => []] : json_decode($brut, true);
        if (!is_array($d) || empty($d['cle'])) throw new RuntimeException('lecture');
        $r = $f($d);
        if ($r === true) {
            $s = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if ($s === false) throw new RuntimeException('ecriture');
            rewind($h);
            if (fwrite($h, $s) !== strlen($s)) throw new RuntimeException('ecriture');
            ftruncate($h, strlen($s));
            fflush($h);
        }
        return $d;
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }
}

function json($code, $x) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($x, JSON_UNESCAPED_UNICODE);
    exit;
}
function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function champ($e, $n, $lignes = false) {
    $v = isset($e[$n]) && is_string($e[$n]) ? $e[$n] : '';
    if (!preg_match('//u', $v)) return '';
    $v = str_replace("\r\n", "\n", $v);
    $v = preg_replace($lignes ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $v);
    return trim($lignes ? preg_replace('/\n{3,}/', "\n\n", $v) : $v);
}
function taille($s) { return preg_match_all('/./us', $s); }

function recevoir() {
    /* Le formulaire ne s'envoie que depuis le site lui-même. */
    $origine = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origine !== '' && $origine !== SITE) json(403, ['erreur' => 'origine']);
    $e = json_decode(file_get_contents('php://input', false, null, 0, 20000), true);
    if (!is_array($e)) json(400, ['erreur' => 'format']);
    /* Robots : champ caché rempli ou envoi en moins de 4 secondes. */
    if (champ($e, 'site') !== '' || (int) ($e['duree'] ?? 0) < 4) json(400, ['erreur' => 'robot']);
    $a = [
        'id' => bin2hex(random_bytes(8)), 'etat' => 'attente', 'recu' => date('Y-m-d'),
        'note' => (int) ($e['note'] ?? 0), 'nom' => champ($e, 'nom'), 'email' => champ($e, 'email'),
        'sejour' => champ($e, 'sejour'), 'quand' => champ($e, 'quand'), 'texte' => champ($e, 'texte', true),
    ];
    $t = taille($a['texte']);
    if ($a['note'] < 1 || $a['note'] > 5 || $a['nom'] === '' || taille($a['nom']) > 60 || taille($a['quand']) > 40
        || !isset(SEJOURS[$a['sejour']]) || $t < 20 || $t > 1500 || strlen($a['email']) > 150
        || !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) json(422, ['erreur' => 'champs']);

    $trop = false;
    $d = donnees(function (&$d) use ($a, &$trop) {
        /* Au plus 3 envois par jour et par visiteur ; l'adresse IP n'est pas gardée en clair. */
        $qui = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $d['cle']);
        $d['envois'] = array_values(array_filter($d['envois'], function ($x) { return $x['t'] > time() - 86400; }));
        $n = count(array_filter($d['envois'], function ($x) use ($qui) { return $x['q'] === $qui; }));
        if ($n >= 3 || count($d['envois']) >= 60) { $trop = true; return false; }
        $d['envois'][] = ['q' => $qui, 't' => time()];
        $d['avis'][] = $a;
        return true;
    });
    if ($trop) json(429, ['erreur' => 'trop']);

    $corps = "Un voyageur vient de laisser un avis sur le site. Il n'est pas encore visible.\n\n"
        . "Note : {$a['note']}/5\nNom : {$a['nom']}\nE-mail : {$a['email']}\nSéjour : " . SEJOURS[$a['sejour']]
        . ($a['quand'] !== '' ? " ({$a['quand']})" : '') . "\n\n{$a['texte']}\n\n"
        . "Le publier ou le supprimer :\n" . SITE . "/avis.php?cle={$d['cle']}#{$a['id']}\n\n"
        . "Ce lien est privé : ne le transférez pas. Gardez-le pour gérer tous vos avis.\n";
    @mail(DESTINATAIRE, '=?UTF-8?B?' . base64_encode("Nouvel avis {$a['note']}/5 à relire") . '?=',
        chunk_split(base64_encode($corps)),
        'From: Berber Nomad Trekking <' . DESTINATAIRE . ">\r\nReply-To: {$a['email']}\r\nMIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64");
    json(201, ['ok' => true]);
}

function gerer() {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer', true);
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
    $cle = is_string($_GET['cle']) ? $_GET['cle'] : '';
    $ok = false;
    $d = donnees(function (&$d) use ($cle, &$ok) {
        if (!($ok = hash_equals($d['cle'], $cle)) || $_SERVER['REQUEST_METHOD'] !== 'POST') return false;
        $id = $_POST['id'] ?? ''; $act = $_POST['action'] ?? '';
        foreach ($d['avis'] as $i => $a) {
            if ($a['id'] !== $id) continue;
            if ($act === 'publier') $d['avis'][$i]['etat'] = 'publie';
            elseif ($act === 'retirer') $d['avis'][$i]['etat'] = 'attente';
            elseif ($act === 'supprimer') array_splice($d['avis'], $i, 1);
            return true;
        }
        return false;
    });
    if (!$ok) { http_response_code(403); exit('Lien non valable.'); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { header('Location: /avis.php?cle=' . $d['cle'], true, 303); exit; }
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gérer les avis</title>'
        . '<style>body{font:17px/1.55 Georgia,serif;background:#fff6e6;color:#3a2110;max-width:720px;margin:0 auto;padding:28px 18px 60px}h1{margin:0 0 6px}article{background:#fffaf0;border:1px solid #d9bd8f;border-radius:16px;padding:20px;margin:18px 0}article:target{border-color:#a63d1c}.t{white-space:pre-line;overflow-wrap:anywhere}.m{color:#6e4e2a;font-size:15px;overflow-wrap:anywhere}form{display:flex;gap:10px;flex-wrap:wrap}button{font:600 16px system-ui,sans-serif;min-height:46px;padding:8px 18px;border-radius:12px;border:1px solid #c8a76e;background:none;color:#3a2110;cursor:pointer}.p{background:#a63d1c;border-color:#a63d1c;color:#fff}details summary{cursor:pointer;margin-top:14px;font-size:15px}</style>'
        . "<h1>Gérer les avis</h1><p>Publiez tous les avis sincères, même les moins bons : la loi interdit de n'afficher que les avis positifs. Supprimez les faux avis, les publicités et les insultes.</p>";
    foreach (['attente' => 'À relire', 'publie' => 'Publiés sur le site'] as $etat => $titre) {
        $liste = array_reverse(array_filter($d['avis'], function ($a) use ($etat) { return $a['etat'] === $etat; }));
        echo "<h2>$titre (" . count($liste) . ')</h2>';
        foreach ($liste as $a) {
            echo '<article id="' . h($a['id']) . '"><b>' . h($a['nom']) . ' · ' . $a['note'] . '/5</b><div class="m">' . h(SEJOURS[$a['sejour']])
                . ($a['quand'] !== '' ? ', ' . h($a['quand']) : '') . ' · reçu le ' . date('d/m/Y', strtotime($a['recu'])) . '<br>' . h($a['email'])
                . '</div><p class="t">' . h($a['texte']) . '</p><form method="post"><input type="hidden" name="id" value="' . h($a['id']) . '">'
                . ($etat === 'attente' ? '<button class="p" name="action" value="publier">Publier</button>' : '<button name="action" value="retirer">Retirer du site</button>')
                . '</form><details><summary>Supprimer définitivement</summary><form method="post"><input type="hidden" name="id" value="' . h($a['id']) . '"><button name="action" value="supprimer">Oui, supprimer cet avis</button></form></details></article>';
        }
    }
    exit;
}

try {
    if (isset($_GET['cle'])) gerer();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') recevoir();
    $d = donnees(function () { return false; });
    $pub = [];
    foreach (array_reverse($d['avis']) as $a) {
        if ($a['etat'] === 'publie') $pub[] = array_intersect_key($a, array_flip(['note', 'nom', 'sejour', 'quand', 'texte', 'recu']));
    }
    json(200, ['avis' => $pub]);
} catch (Throwable $x) {
    error_log('avis.php : ' . $x->getMessage());
    json(500, ['erreur' => 'serveur']);
}
