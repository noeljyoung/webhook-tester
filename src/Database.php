<?php
// src/Database.php

namespace WebhookTester;

class Database {
    private $pdo;
    
    public function __construct($dbPath = __DIR__ . '/../storage/webhooks.db') {
        // Ensure storage directory exists
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        $this->pdo = new \PDO('sqlite:' . $dbPath);
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->createTables();
    }
    
    private function createTables() {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS endpoints (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                endpoint_id TEXT UNIQUE NOT NULL,
                created_at INTEGER NOT NULL,
                last_request_at INTEGER,
                request_count INTEGER DEFAULT 0
            )
        ');
        
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                endpoint_id TEXT NOT NULL,
                method TEXT NOT NULL,
                headers TEXT NOT NULL,
                query_params TEXT,
                body TEXT,
                ip_address TEXT,
                user_agent TEXT,
                received_at INTEGER NOT NULL,
                FOREIGN KEY (endpoint_id) REFERENCES endpoints(endpoint_id)
            )
        ');
        
        $this->pdo->exec('
            CREATE INDEX IF NOT EXISTS idx_endpoint_id ON requests(endpoint_id)
        ');
        
        $this->pdo->exec('
            CREATE INDEX IF NOT EXISTS idx_received_at ON requests(received_at)
        ');
    }
    
    public function createEndpoint($endpointId) {
        $stmt = $this->pdo->prepare('
            INSERT INTO endpoints (endpoint_id, created_at) 
            VALUES (?, ?)
        ');
        
        return $stmt->execute([$endpointId, time()]);
    }
    
    public function endpointExists($endpointId) {
        $stmt = $this->pdo->prepare('
            SELECT COUNT(*) FROM endpoints WHERE endpoint_id = ?
        ');
        $stmt->execute([$endpointId]);
        return $stmt->fetchColumn() > 0;
    }
    
    public function saveRequest($endpointId, $data) {
        // Update endpoint stats
        $stmt = $this->pdo->prepare('
            UPDATE endpoints 
            SET last_request_at = ?, request_count = request_count + 1 
            WHERE endpoint_id = ?
        ');
        $stmt->execute([time(), $endpointId]);
        
        // Save request
        $stmt = $this->pdo->prepare('
            INSERT INTO requests (
                endpoint_id, method, headers, query_params, 
                body, ip_address, user_agent, received_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        
        $stmt->execute([
            $endpointId,
            $data['method'],
            json_encode($data['headers']),
            json_encode($data['query_params']),
            $data['body'],
            $data['ip_address'],
            $data['user_agent'],
            time()
        ]);
        
        return $this->pdo->lastInsertId();
    }
    
    public function getRequests($endpointId, $limit = 100) {
        $stmt = $this->pdo->prepare('
            SELECT * FROM requests 
            WHERE endpoint_id = ? 
            ORDER BY received_at DESC 
            LIMIT ?
        ');
        $stmt->execute([$endpointId, $limit]);
        
        $requests = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $row['headers'] = json_decode($row['headers'], true);
            $row['query_params'] = json_decode($row['query_params'], true);
            $requests[] = $row;
        }
        
        return $requests;
    }
    
    public function getRequest($requestId) {
        $stmt = $this->pdo->prepare('SELECT * FROM requests WHERE id = ?');
        $stmt->execute([$requestId]);
        
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row) {
            $row['headers'] = json_decode($row['headers'], true);
            $row['query_params'] = json_decode($row['query_params'], true);
        }
        
        return $row;
    }
    
    public function getEndpointStats($endpointId) {
        $stmt = $this->pdo->prepare('
            SELECT * FROM endpoints WHERE endpoint_id = ?
        ');
        $stmt->execute([$endpointId]);
        
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }
    
    public function deleteOldRequests($days = 7) {
        $cutoff = time() - ($days * 86400);
        
        $stmt = $this->pdo->prepare('
            DELETE FROM requests WHERE received_at < ?
        ');
        
        return $stmt->execute([$cutoff]);
    }
}