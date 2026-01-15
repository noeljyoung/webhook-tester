<?php
// public/index.php

require_once __DIR__ . '/../vendor/autoload.php';

use WebhookTester\Database;
use WebhookTester\Router;

// Serve static files in development
$requestUri = $_SERVER['REQUEST_URI'];
$path = parse_url($requestUri, PHP_URL_PATH);

if ($path !== '/' && $path !== '/index.php' && file_exists(__DIR__ . $path)) {
    return false; // Let PHP's built-in server handle it
}

// Handle API requests
if (strpos($path, '/api/') === 0 || strpos($path, '/catch/') === 0) {
    $db = new Database();
    $router = new Router($db);
    $router->handleRequest();
    exit;
}

// Serve the main HTML page
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Webhook Tester</title>
    <link rel="stylesheet" href="/assets/styles.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>🪝 Webhook Tester</h1>
            <p class="subtitle">Inspect and debug webhooks in real-time</p>
        </header>

        <div class="main-content">
            <!-- Create Endpoint Section -->
            <div id="create-section" class="card">
                <h2>Create New Endpoint</h2>
                <button id="create-endpoint-btn" class="btn btn-primary">Generate Webhook URL</button>
            </div>

            <!-- Endpoint Display Section -->
            <div id="endpoint-section" class="card" style="display: none;">
                <h2>Your Webhook Endpoint</h2>
                <div class="endpoint-url-container">
                    <input type="text" id="endpoint-url" readonly>
                    <button id="copy-url-btn" class="btn btn-secondary">Copy</button>
                </div>
                <div class="stats">
                    <div class="stat">
                        <span class="stat-label">Requests:</span>
                        <span id="request-count" class="stat-value">0</span>
                    </div>
                    <div class="stat">
                        <span class="stat-label">Last Request:</span>
                        <span id="last-request" class="stat-value">Never</span>
                    </div>
                    <div class="stat">
                        <span class="stat-label">Status:</span>
                        <span id="connection-status" class="stat-value status-disconnected">Disconnected</span>
                    </div>
                </div>
            </div>

            <!-- Requests List -->
            <div id="requests-section" class="card" style="display: none;">
                <h2>Incoming Requests</h2>
                <div id="requests-list"></div>
            </div>

            <!-- Request Details -->
            <div id="details-section" class="card" style="display: none;">
                <h2>Request Details</h2>
                <button id="close-details-btn" class="btn btn-secondary">Close</button>
                
                <div class="details-content">
                    <div class="detail-group">
                        <h3>General</h3>
                        <div class="detail-row">
                            <span class="detail-label">Method:</span>
                            <span id="detail-method" class="detail-value"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Time:</span>
                            <span id="detail-time" class="detail-value"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">IP Address:</span>
                            <span id="detail-ip" class="detail-value"></span>
                        </div>
                    </div>

                    <div class="detail-group">
                        <h3>Headers</h3>
                        <button id="copy-headers-btn" class="btn btn-small">Copy</button>
                        <pre id="detail-headers" class="code-block"></pre>
                    </div>

                    <div class="detail-group">
                        <h3>Query Parameters</h3>
                        <button id="copy-query-btn" class="btn btn-small">Copy</button>
                        <pre id="detail-query" class="code-block"></pre>
                    </div>

                    <div class="detail-group">
                        <h3>Body</h3>
                        <button id="copy-body-btn" class="btn btn-small">Copy</button>
                        <button id="copy-curl-btn" class="btn btn-small">Copy as cURL</button>
                        <pre id="detail-body" class="code-block"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="/assets/app.bundle.js"></script>
</body>
</html>