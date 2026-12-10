<?php
// Suppress deprecated/notice output so JSON responses stay clean
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/services/Neo4jService.php';
require_once __DIR__ . '/services/AIService.php';

// CORS headers - allow Vue dev server
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri    = trim($uri, '/');

// Remove leading "api/topics" prefix if present
$uri = preg_replace('#^api/topics/?#', '', $uri);

function respond(mixed $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function respondError(string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['error' => $message]);
    exit;
}

try {
    // POST /api/topics/relate
    if ($method === 'POST' && $uri === 'relate') {
        $id1 = $_GET['id1'] ?? '';
        $id2 = $_GET['id2'] ?? '';
        if (!$id1 || !$id2) respondError('id1 and id2 are required');
        respond(relateTopics($id1, $id2));
    }

    // GET /api/topics/path
    if ($method === 'GET' && $uri === 'path') {
        $start = $_GET['start'] ?? '';
        if (!$start) respondError('start parameter required');
        respond(getLearningPath($start));
    }

    // GET /api/topics/recommend
    if ($method === 'GET' && $uri === 'recommend') {
        $current = $_GET['current'] ?? '';
        if (!$current) respondError('current parameter required');
        $learned = isset($_GET['learned']) ? (array)$_GET['learned'] : [];
        respond(getRecommendations($current, $learned));
    }

    // GET /api/topics/ai-recommend
    if ($method === 'GET' && $uri === 'ai-recommend') {
        $topic = $_GET['topic'] ?? '';
        if (!$topic) respondError('topic parameter required');
        respond(getAISuggestion($topic));
    }

    // POST /api/topics/chat
    if ($method === 'POST' && $uri === 'chat') {
        $body          = json_decode(file_get_contents('php://input'), true) ?? [];
        $messages      = $body['messages'] ?? [];
        $selectedTopic = $body['selectedTopic'] ?? '';
        $graphCtx      = !empty($selectedTopic) ? getGraphContextForAI($selectedTopic) : '';
        $reply         = completeChat($messages, $selectedTopic, $graphCtx);
        respond(['reply' => $reply]);
    }

    // DELETE /api/topics/{id}
    if ($method === 'DELETE' && !empty($uri)) {
        $id = urldecode($uri);
        deleteTopic($id);
        http_response_code(204);
        exit;
    }

    // GET /api/topics
    if ($method === 'GET' && $uri === '') {
        respond(getAllTopics());
    }

    // POST /api/topics
    if ($method === 'POST' && $uri === '') {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $name = trim($body['name'] ?? '');
        if (!$name) respondError('Topic name is required');
        respond(addTopic($name), 201);
    }

    respondError('Route not found', 404);

} catch (RuntimeException $e) {
    respondError($e->getMessage(), 400);
} catch (Throwable $e) {
    respondError('Server error: ' . $e->getMessage(), 500);
}
