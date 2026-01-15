<?php
// src/Router.php

namespace WebhookTester;

class Router {
    private $db;
    private $wsClients = [];
    
    public function __construct(Database $db) {
        $this->db = $db;
    }
    
    public function handleRequest() {
        $method = $_SERVER['REQUEST_METHOD'];
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        
        // CORS headers
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
        
        // Route handling
        if ($path === '/api/create-endpoint') {
            $this->createEndpoint();
        } elseif (preg_match('#^/api/endpoint/([a-zA-Z0-9]+)$#', $path, $matches)) {
            $this->getEndpointData($matches[1]);
        } elseif (preg_match('#^/api/request/([0-9]+)$#', $path, $matches)) {
            $this->getRequest($matches[1]);
        } elseif (preg_match('#^/catch/([a-zA-Z0-9]+)$#', $path, $matches)) {
            $this->catchWebhook($matches[1]);
        } else {
            $this->notFound();
        }
    }
    
    private function createEndpoint() {
        $endpointId = $this->generateEndpointId();
        
        if ($this->db->createEndpoint($endpointId)) {
            $this->jsonResponse([
                'success' => true,
                'endpointId' => $endpointId,
                'url' => $this->getBaseUrl() . '/catch/' . $endpointId
            ]);
        } else {
            $this->jsonResponse([
                'success' => false,
                'error' => 'Failed to create endpoint'
            ], 500);
        }
    }
    
    private function getEndpointData($endpointId) {
        if (!$this->db->endpointExists($endpointId)) {
            $this->jsonResponse([
                'success' => false,
                'error' => 'Endpoint not found'
            ], 404);
            return;
        }
        
        $stats = $this->db->getEndpointStats($endpointId);
        $requests = $this->db->getRequests($endpointId);
        
        $this->jsonResponse([
            'success' => true,
            'stats' => $stats,
            'requests' => $requests
        ]);
    }
    
    private function getRequest($requestId) {
        $request = $this->db->getRequest($requestId);
        
        if (!$request) {
            $this->jsonResponse([
                'success' => false,
                'error' => 'Request not found'
            ], 404);
            return;
        }
        
        $this->jsonResponse([
            'success' => true,
            'request' => $request
        ]);
    }
    
    private function catchWebhook($endpointId) {
        if (!$this->db->endpointExists($endpointId)) {
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint not found']);
            return;
        }
        
        // Capture all request data
        $requestData = [
            'method' => $_SERVER['REQUEST_METHOD'],
            'headers' => $this->getAllHeaders(),
            'query_params' => $_GET,
            'body' => file_get_contents('php://input'),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];
        
        // Save to database
        $requestId = $this->db->saveRequest($endpointId, $requestData);
        
        // Add ID to response data
        $requestData['id'] = $requestId;
        $requestData['received_at'] = time();
        
        // Notify WebSocket clients
        $this->notifyWebSocketClients($endpointId, $requestData);
        
        // Return success response
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'message' => 'Webhook received',
            'requestId' => $requestId
        ]);
    }
    
    private function notifyWebSocketClients($endpointId, $requestData) {
        // Write to a file that the WebSocket server can read
        // Or use a message queue in production
        $notifyFile = __DIR__ . '/../storage/notify.json';
        
        file_put_contents($notifyFile, json_encode([
            'endpointId' => $endpointId,
            'request' => $requestData,
            'timestamp' => microtime(true)
        ]) . "\n", FILE_APPEND);
    }
    
    private function getAllHeaders() {
        $headers = [];
        
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $headers[$headerName] = $value;
            }
        }
        
        // Add content-type if exists
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
        }
        
        return $headers;
    }
    
    private function generateEndpointId($length = 12) {
        $characters = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $id = '';
        
        for ($i = 0; $i < $length; $i++) {
            $id .= $characters[random_int(0, strlen($characters) - 1)];
        }
        
        return $id;
    }
    
    private function getBaseUrl() {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        return $protocol . '://' . $host;
    }
    
    private function jsonResponse($data, $statusCode = 200) {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
    }
    
    private function notFound() {
        http_response_code(404);
        echo json_encode(['error' => 'Not found']);
    }
}