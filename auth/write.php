<?php
/*
 * Écriture pour les visiteurs connectés par le CAS Paris 8 (sans clé API Omeka personnelle)
 * POST write.php { token, method, path, body }
 *   - token  : jeton signé délivré par auth.php après la connexion CAS (valable 8 h)
 *   - method : POST (créer), PUT (modifier) ou DELETE (supprimer)
 *   - path   : /items ou /items/{id}
 * La clé Omeka utilisée reste sur le serveur (config.php) : elle n'est jamais envoyée au navigateur.
 * Chaque item créé reçoit dcterms:creator = « login - CAS paris 8 » ; un visiteur ne peut
 * modifier ou supprimer que les items dont il est le créateur.
 */
$cfg = require __DIR__ . '/config.php';
// Réglages de l'écriture des visiteurs CAS : dans config.php ou dans visitor.php (facultatif)
if (is_file(__DIR__ . '/visitor.php')) $cfg = array_merge($cfg, require __DIR__ . '/visitor.php');

header('Access-Control-Allow-Origin: ' . $cfg['allowed_origin']);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

function reply($code, $data) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function b64url_decode($s) { return base64_decode(strtr($s, '-_', '+/')); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['error' => 'Méthode non autorisée']);
if (empty($cfg['session_secret']) || empty($cfg['visitor_key']['key_identity']))
    reply(500, ['error' => 'session_secret / visitor_key manquants dans config.php']);

$in = json_decode(file_get_contents('php://input'), true) ?: [];

/* ---- 1. Vérification du jeton ---- */
$parts = explode('.', $in['token'] ?? '');
if (count($parts) !== 2) reply(401, ['error' => 'Jeton absent ou invalide']);
$expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $parts[0], $cfg['session_secret'], true)), '+/', '-_'), '=');
if (!hash_equals($expected, $parts[1])) reply(401, ['error' => 'Jeton invalide']);
$tok = json_decode(b64url_decode($parts[0]), true);
if (!$tok || ($tok['exp'] ?? 0) < time()) reply(401, ['error' => 'Session expirée : reconnecte-toi']);
[$provider, $account] = array_pad(explode(':', $tok['id'] ?? '', 2), 2, '');
if (!in_array($provider, $cfg['visitor_providers'] ?? ['cas'], true) || $account === '')
    reply(403, ['error' => 'Ce mode de connexion ne permet pas l\'écriture']);
$services = ['cas' => 'CAS paris 8', 'github' => 'GitHub', 'google' => 'Google'];
$creator = $account . ' - ' . ($services[$provider] ?? $provider);

/* ---- 2. Requête autorisée ? ---- */
$method = strtoupper($in['method'] ?? '');
$path = $in['path'] ?? '';
if (!($method === 'POST' && $path === '/items') &&
    !(in_array($method, ['PUT', 'DELETE'], true) && preg_match('#^/items/(\d+)$#', $path)))
    reply(403, ['error' => 'Opération non autorisée']);

/* ---- 3. Appels à l'API Omeka avec la clé du serveur ---- */
$API = rtrim($cfg['omeka_api'] ?? 'https://humanum-p8.fr/omk_artificialinquiries/api', '/');
function omeka($method, $path, $params = [], $body = null) {
    global $API, $cfg;
    $params += ['key_identity' => $cfg['visitor_key']['key_identity'], 'key_credential' => $cfg['visitor_key']['key_credential']];
    $ch = curl_init($API . $path . '?' . http_build_query($params));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $res = curl_exec($ch);
    if ($res === false) reply(502, ['error' => 'Appel à Omeka impossible : ' . curl_error($ch)]);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, $res];
}
function isCreator($item, $creator) {
    foreach ($item['dcterms:creator'] ?? [] as $v) if (($v['@value'] ?? '') === $creator) return true;
    return false;
}
// Seules les classes de l'exercice (avec les concepts SKOS) et de l'enquête peuvent être créées
$ALLOWED = ['artinq:Tache', 'artinq:LLM', 'artinq:Prompt', 'artinq:ReponseLLM',
            'artinq:Participant', 'artinq:Enquete', 'artinq:Passation', 'skos:Concept'];
function checkClass($body) {
    global $ALLOWED;
    $id = (int)($body['o:resource_class']['o:id'] ?? 0);
    [$s, $r] = omeka('GET', '/resource_classes/' . $id);
    $term = json_decode($r, true)['o:term'] ?? '';
    if ($s !== 200 || !in_array($term, $ALLOWED, true)) reply(403, ['error' => 'Classe non autorisée']);
}

if ($method !== 'POST') {               // modification / suppression : uniquement ses propres items
    [$s, $r] = omeka('GET', $path);
    if ($s !== 200) reply($s, json_decode($r, true) ?: ['error' => 'Item introuvable']);
    if (!isCreator(json_decode($r, true), $creator)) reply(403, ['error' => 'Seul l\'auteur de cet item peut le modifier']);
}

$body = null;
if ($method !== 'DELETE') {
    $body = is_array($in['body'] ?? null) ? $in['body'] : reply(400, ['error' => 'Contenu manquant']);
    checkClass($body);
    // Le créateur est toujours fixé par le serveur, jamais par le navigateur
    [$s, $r] = omeka('GET', '/properties', ['term' => 'dcterms:creator']);
    $pid = json_decode($r, true)[0]['o:id'] ?? null;
    if (!$pid) reply(500, ['error' => 'Propriété dcterms:creator introuvable']);
    $body['dcterms:creator'] = [['type' => 'literal', 'property_id' => $pid, '@value' => $creator]];
    unset($body['o:owner']);
}

[$s, $r] = omeka($method, $path, [], $body);
http_response_code($s);
echo $s === 204 ? '' : $r;
