<?php
require_once __DIR__ . '/../config/db.php';

function groq_chat(array $messages): string {
    $apiKey = GROQ_API_KEY;

    if (empty($apiKey) || $apiKey === 'YOUR_GROQ_API_KEY_HERE') {
        return fallbackSteps('the topic');
    }

    $payload = json_encode([
        'model'    => GROQ_MODEL,
        'messages' => $messages,
    ]);

    $ch = curl_init(GROQ_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        // Use bundled CA cert on Windows where PHP may lack one
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_CAINFO         => __DIR__ . '/../../cacert.pem',
    ]);
    $raw   = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($errno) return 'AI service connection failed: ' . $error;

    $data = json_decode($raw, true);
    return $data['choices'][0]['message']['content'] ?? 'No response from AI.';
}

function getAISuggestion(string $topic): string {
    return groq_chat([
        ['role' => 'user', 'content' => "Give a simple 3-step learning path for $topic"],
    ]);
}

function completeChat(array $messages, string $selectedTopic, string $graphContext): string {
    if (empty($messages)) return 'Send at least one user message.';

    $systemPrompt = 'You are a concise learning assistant for a personal knowledge graph of technical topics. ';
    if (!empty($selectedTopic)) {
        $systemPrompt .= "The user selected \"$selectedTopic\" in the graph. ";
    }
    if (!empty($graphContext)) {
        $systemPrompt .= "\n$graphContext\n";
    }
    $systemPrompt .= 'Use plain text; prefer short paragraphs or bullet lists.';

    $apiMessages = [['role' => 'system', 'content' => $systemPrompt]];
    foreach ($messages as $m) {
        if (in_array($m['role'] ?? '', ['user', 'assistant'])) {
            $apiMessages[] = ['role' => $m['role'], 'content' => $m['content']];
        }
    }

    return groq_chat($apiMessages);
}

function fallbackSteps(string $topic): string {
    return "AI Suggestion:\n1. Start with basics of $topic\n2. Practice intermediate concepts\n3. Build real-world projects";
}
