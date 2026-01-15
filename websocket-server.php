<?php
// websocket-server.php

require_once __DIR__ . '/vendor/autoload.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;
use WebhookTester\WebhookServer;

// Configuration
$port = 8080;
$host = '0.0.0.0';

echo "=================================\n";
echo "  Webhook Tester WebSocket Server\n";
echo "=================================\n\n";
echo "Starting WebSocket server...\n";
echo "Host: {$host}\n";
echo "Port: {$port}\n";
echo "Press Ctrl+C to stop\n\n";

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    // Create the WebSocket handler
    $webhookServer = new WebhookServer();
    
    // Wrap it in WebSocket protocol handler
    $wsServer = new WsServer($webhookServer);
    
    // Wrap in HTTP server
    $httpServer = new HttpServer($wsServer);
    
    // Create the IO server
    $server = IoServer::factory(
        $httpServer,
        $port,
        $host
    );
    
    echo "✓ WebSocket server is running!\n";
    echo "✓ Waiting for connections...\n";
    echo "✓ Connect to: ws://{$host}:{$port}\n\n";
    
    // Run the server
    $server->run();
} catch (Exception $e) {
    echo "✗ Error starting server: {$e->getMessage()}\n";
    echo "Stack trace:\n{$e->getTraceAsString()}\n";
    exit(1);
}