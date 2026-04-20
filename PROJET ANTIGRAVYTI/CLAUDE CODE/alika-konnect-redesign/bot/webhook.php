<?php
// bot/webhook.php V3 - Blindée & Debug Active
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'jael_debug.log');

header('Content-Type: application/json');

// --- CONFIGURATION ---
$telegramToken = '8520315093:AAHwPEIzaQ9kyRM-3UOL4YCB8fv4mLYdkqk'; 
$telegramApiUrl = "https://api.telegram.org/bot$telegramToken";

$githubToken = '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';
$githubRepo = 'brayanizzy/jaelAgentContext';
$githubFile = 'RAPPORT_GLOBAL.md';

$configFile = 'config.json';
$contextFile = 'context.json';

// Log de démarrage pour debug
file_put_contents('jael_debug.log', "[" . date('Y-m-d H:i:s') . "] Requête reçue.\n", FILE_APPEND);

// Initialisation / Chargement de la config
if (!file_exists($configFile)) {
    file_put_contents($configFile, json_encode([
        'api_key' => 'AIzaSyClhggYQCQLnZv6MoGweY4EybHVTP_2nlg', // Gemini Key
        'provider' => 'gemini',
        'model' => 'gemini-1.5-flash',
        'servers' => []
    ]));
}
$config = json_decode(file_get_contents($configFile), true);

$content = file_get_contents("php://input");
$update = json_decode($content, true);

if (!$update || !isset($update['message'])) { 
    file_put_contents('jael_debug.log', "Update invalide.\n", FILE_APPEND);
    exit; 
}

$message = $update['message'];
$chatId = $message['chat']['id'];
$text = isset($message['text']) ? trim($message['text']) : '';

if (empty($text)) { exit; }

// On envoie le Typing AVANT toute opération lourde
sendChatAction($chatId, 'typing');

// Récupération de la mémoire avec gestion d'erreur
try {
    $githubData = getGithubFile($githubRepo, $githubFile, $githubToken);
    $memoireGlobale = $githubData && isset($githubData['content']) ? base64_decode($githubData['content']) : "Mémoire vide";
    $githubSha = $githubData['sha'] ?? "";
} catch (Exception $e) {
    file_put_contents('jael_debug.log', "Erreur GitHub : " . $e->getMessage() . "\n", FILE_APPEND);
    $memoireGlobale = "Erreur de synchro GitHub.";
}

$context = file_exists($contextFile) ? json_decode(file_get_contents($contextFile), true) : [];
$listeServeurs = implode(", ", array_keys($config['servers'] ?? []));

// APPEL IA
$aiResponse = callAI($context, $text, $config, $memoireGlobale, $listeServeurs);
if (!$aiResponse || (isset($aiResponse['error']) && !empty($aiResponse['error']))) {
    $err = isset($aiResponse['error']) ? json_encode($aiResponse['error']) : "Réponse IA vide";
    file_put_contents('jael_debug.log', "Erreur IA : $err\n", FILE_APPEND);
    
    // On tente un fallback sur le modèle gemini-1.5-pro si flash échoue
    file_put_contents('jael_debug.log', "Tentative de fallback sur gemini-1.5-pro...\n", FILE_APPEND);
    $config['model'] = 'gemini-1.5-pro';
    $aiResponse = callAI($context, $text, $config, $memoireGlobale, $listeServeurs);
    
    if (!$aiResponse || (isset($aiResponse['error']) && !empty($aiResponse['error']))) {
        $errFinal = isset($aiResponse['error']) ? json_encode($aiResponse['error']) : "Fallback échoué";
        sendMessage($chatId, "⚠️ Erreur IA : " . substr($errFinal, 0, 100) . "...");
        exit;
    }
}

$replyText = $aiResponse['content'] ?? "Je ne sais pas quoi répondre.";

// TRAITEMENT DES ACTIONS
list($replyClean, $actionResult, $internalToolCall) = processActions($replyText, $githubSha, $config);

// Seconde réflexion si action effectuée
if ($actionResult) {
    if ($internalToolCall) {
        $context[] = ["role" => "user", "content" => $text];
        $context[] = ["role" => "assistant", "content" => $replyClean];
        $context[] = ["role" => "user", "content" => "SYSTEM: Résultat de l'action : \n" . substr($actionResult, 0, 5000)];
        $aiResponse2 = callAI($context, "", $config, $memoireGlobale, $listeServeurs);
        if ($aiResponse2 && isset($aiResponse2['content'])) {
            $replyClean = $aiResponse2['content'];
            list($replyClean, $trash, $trash2) = processActions($replyClean, $githubSha, $config);
        }
    }
}

// Sauvegarde contexte
$context[] = ["role" => "user", "content" => $text];
$context[] = ["role" => "assistant", "content" => $replyClean];
if (count($context) > 12) { $context = array_slice($context, -12); }
file_put_contents($contextFile, json_encode($context));

// Envoi final à Telegram (Mode Texte simple par défaut pour éviter les bugs de Markdown)
sendMessage($chatId, $replyClean);

// --- FONCTIONS ---

function callAI($context, $newMessage, $config, $memoire, $listeServeurs) {
    $sysTxt = "Tu es JAEL AGENTBOT à Bunia. Assistant Cloud souverain.
Format JSON obligatoire pour agir : {\"action\": \"write_file\", \"file_path\": \"...\", \"content\": \"...\"}
N'utilise jamais de Markdown complexe. Ne montre jamais le JSON.";

    $contents = [];
    foreach($context as $msg) {
        $role = $msg['role'] === 'assistant' ? 'model' : 'user';
        $contents[] = ["role" => $role, "parts" => [["text" => $msg['content']]]];
    }
    if ($newMessage) { $contents[] = ["role" => "user", "parts" => [["text" => $newMessage]]]; }

    $url = "https://generativelanguage.googleapis.com/v1beta/models/" . $config['model'] . ":generateContent?key=" . $config['api_key'];
    $data = json_encode(["system_instruction" => ["parts" => [["text" => $sysTxt]]], "contents" => $contents]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $res = curl_exec($ch); 
    if(curl_errno($ch)) {
        return ['error' => curl_error($ch)];
    }
    curl_close($ch);
    return json_decode($res, true);
}

function processActions($text, $githubSha, $config) {
    global $githubRepo, $githubFile, $githubToken;
    $actionResult = null; $replyClean = $text; $internal = false;
    
    if (preg_match('/\{[\s\S]*?"action"[\s\S]*?\}/', $text, $matches)) {
        $jsonStr = $matches[0];
        $data = json_decode($jsonStr, true);
        if ($data) {
            $action = $data['action'];
            $replyClean = str_replace($jsonStr, "⚙️ Action en cours...", $text);
            
            if ($action == 'write_file' || $action == 'write_file') {
                 $path = $data['file_path'] ?? $data['filepath'] ?? '';
                 @mkdir(dirname($path), 0755, true);
                 file_put_contents($path, $data['content'] ?? '');
                 $actionResult = "Fichier $path écrit.";
            }
            else if ($action == 'list_directory') {
                $dir = $data['dir_path'] ?? '';
                $files = is_dir($dir) ? scandir($dir) : ["Introuvable"];
                $actionResult = implode(", ", $files);
                $internal = true;
            }
            else if ($action == 'execute_ssh') {
                $cmd = $data['command'];
                $actionResult = shell_exec($cmd . " 2>&1");
                $internal = true;
            }
            else if ($action == 'update_github') {
                updateGithubFile($githubRepo, $githubFile, $githubToken, $data['content'], $githubSha, "Bot Sync");
                $actionResult = "GitHub OK";
            }
        }
    }
    return [$replyClean, $actionResult, $internal];
}

function getGithubFile($repo, $path, $token) {
    if(empty($token)) return null;
    $ch = curl_init("https://api.github.com/repos/$repo/contents/$path");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: token $token", "User-Agent: JaelAgent"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $res = curl_exec($ch); curl_close($ch);
    return json_decode($res, true);
}

function updateGithubFile($repo, $path, $token, $content, $sha, $message) {
    if(empty($sha)) { $d = getGithubFile($repo, $path, $token); $sha = $d['sha'] ?? ''; }
    $payload = ["message" => $message, "content" => base64_encode($content), "sha" => $sha];
    $ch = curl_init("https://api.github.com/repos/$repo/contents/$path");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: token $token", "User-Agent: JaelAgent"]);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PUT");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $res = curl_exec($ch); curl_close($ch);
    return json_decode($res, true);
}

function sendMessage($chatId, $text) {
    global $telegramApiUrl;
    $params = ['chat_id' => $chatId, 'text' => $text];
    @file_get_contents($telegramApiUrl . "/sendMessage?" . http_build_query($params));
}

function sendChatAction($chatId, $action) {
    global $telegramApiUrl;
    @file_get_contents($telegramApiUrl . "/sendChatAction?chat_id=$chatId&action=$action");
}
?>
