<?php
require_once __DIR__ . '/header.php';


header('Access-Control-Allow-Origin: ' . ALLOWBASE);

header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

header('Access-Control-Allow-Headers: Content-Type, Authorization');

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

echo json_encode(AnalyzeCode($_POST['data'] ?? null), JSON_THROW_ON_ERROR);
