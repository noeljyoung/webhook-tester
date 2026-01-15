<?php
// src/WebhookServer.php - Simplified working version

namespace WebhookTester;

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use MessagePack\MessagePack;

class WebhookServer implements MessageComponentInterface {
    protected $clients;
    protected $endpointSubscriptions = [];
    
    public function __construct() {
        $this->clients = new \SplObjectStorage;
    }
    
    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        echo "[{$conn->resourceId}] Client connected\n";
        
        // Send welcome message after connection is established
        // Use a simple JSON text message initially to verify connection works
        $welcome = json_encode([
            'type' => 'connected',
            'connectionId' => $conn->resourceId,
            'timestamp' => time()
        ]);
        
        $conn->send($welcome);
    }
    
    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            echo "[{$from->resourceId}] Message received, type: " . get_class($msg) . "\n";
            
            // Check if message is binary
            if (method_exists($msg, 'isBinary') && $msg->isBinary()) {
                $payload = $msg->getPayload();
                echo "Binary payload length: " . strlen($payload) . "\n";
                
                $data = MessagePack::unpack($payload);
                echo "Decoded: " . json_encode($data) . "\n";
                $this->handleMessage($from, $data);
            } else {
                // Handle as text/JSON
                $msgStr = (string)$msg;
                echo "Text message: {$msgStr}\n";
                
                $data = json_decode($msgStr, true);
                if ($data) {
                    $this->handleMessage($from, $data);
                }
            }
        } catch (\Exception $e) {
            echo "Error: {$e->getMessage()}\n";
            echo "Stack trace: " . $e->getTraceAsString() . "\n";
            $this->sendMessage($from, [
                'type' => 'error',
                'message' => $e->getMessage()
            ]);
        }
    }
    
    public function onClose(ConnectionInterface $conn) {
        // Remove from all subscriptions
        foreach ($this->endpointSubscriptions as $endpointId => $connections) {
            if (isset($connections[$conn->resourceId])) {
                unset($this->endpointSubscriptions[$endpointId][$conn->resourceId]);
                
                if (empty($this->endpointSubscriptions[$endpointId])) {
                    unset($this->endpointSubscriptions[$endpointId]);
                }
            }
        }
        
        $this->clients->detach($conn);
        echo "[{$conn->resourceId}] Client disconnected\n";
    }
    
    public function onError(ConnectionInterface $conn, \Exception $e) {
        echo "Error: {$e->getMessage()}\n";
        $conn->close();
    }
    
    protected function handleMessage(ConnectionInterface $from, array $data) {
        $type = $data['type'] ?? 'unknown';
        echo "[{$from->resourceId}] Handling message type: {$type}\n";
        
        switch ($type) {
            case 'subscribe':
                $this->handleSubscribe($from, $data);
                break;
                
            case 'unsubscribe':
                $this->handleUnsubscribe($from, $data);
                break;
                
            case 'ping':
                $this->handlePing($from);
                break;
                
            default:
                $this->sendMessage($from, [
                    'type' => 'error',
                    'message' => "Unknown message type: {$type}"
                ]);
        }
    }
    
    protected function handleSubscribe(ConnectionInterface $conn, array $data) {
        $endpointId = $data['endpointId'] ?? null;
        
        if (!$endpointId) {
            $this->sendMessage($conn, [
                'type' => 'error',
                'message' => 'endpointId required'
            ]);
            return;
        }
        
        if (!isset($this->endpointSubscriptions[$endpointId])) {
            $this->endpointSubscriptions[$endpointId] = [];
        }
        
        $this->endpointSubscriptions[$endpointId][$conn->resourceId] = $conn;
        
        $this->sendMessage($conn, [
            'type' => 'subscribed',
            'endpointId' => $endpointId
        ]);
        
        echo "[{$conn->resourceId}] Subscribed to endpoint: {$endpointId}\n";
    }
    
    protected function handleUnsubscribe(ConnectionInterface $conn, array $data) {
        $endpointId = $data['endpointId'] ?? null;
        
        if ($endpointId && isset($this->endpointSubscriptions[$endpointId][$conn->resourceId])) {
            unset($this->endpointSubscriptions[$endpointId][$conn->resourceId]);
            
            $this->sendMessage($conn, [
                'type' => 'unsubscribed',
                'endpointId' => $endpointId
            ]);
        }
    }
    
    protected function handlePing(ConnectionInterface $conn) {
        $this->sendMessage($conn, [
            'type' => 'pong',
            'timestamp' => microtime(true)
        ]);
    }
    
    public function broadcastRequest($endpointId, $requestData) {
        if (!isset($this->endpointSubscriptions[$endpointId])) {
            echo "No subscribers for endpoint: {$endpointId}\n";
            return;
        }
        
        $message = [
            'type' => 'new_request',
            'endpointId' => $endpointId,
            'request' => $requestData
        ];
        
        $count = 0;
        foreach ($this->endpointSubscriptions[$endpointId] as $conn) {
            $this->sendMessage($conn, $message);
            $count++;
        }
        
        echo "Broadcasted request to {$count} clients\n";
    }
    
    /**
     * Send message (tries MessagePack first, falls back to JSON)
     */
    protected function sendMessage(ConnectionInterface $conn, array $data) {
        try {
            // Try to send as MessagePack binary
            $binary = MessagePack::pack($data);
            $conn->send($binary);
            echo "[{$conn->resourceId}] Sent binary message (" . strlen($binary) . " bytes)\n";
        } catch (\Exception $e) {
            // Fallback to JSON text
            echo "MessagePack failed, using JSON: {$e->getMessage()}\n";
            $json = json_encode($data);
            $conn->send($json);
        }
    }
}