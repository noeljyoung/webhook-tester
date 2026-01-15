#!/bin/bash
# start.sh - Start both servers

echo "Starting Webhook Tester..."
echo ""

# Check if composer dependencies are installed
if [ ! -d "vendor" ]; then
    echo "Installing dependencies..."
    composer install
    echo ""
fi

# Create storage directory if it doesn't exist
mkdir -p storage

# Start WebSocket server in background
echo "Starting WebSocket server on port 8080..."
php websocket-server.php > storage/websocket.log 2>&1 &
WEBSOCKET_PID=$!
echo "WebSocket server PID: $WEBSOCKET_PID"
echo $WEBSOCKET_PID > storage/websocket.pid

# Wait a moment for WebSocket server to start
sleep 2

# Start HTTP server
echo "Starting HTTP server on port 8000..."
echo ""
echo "=================================="
echo "  Webhook Tester is running!"
echo "=================================="
echo ""
echo "  HTTP Server:  http://localhost:8000"
echo "  WebSocket:    ws://localhost:8080"
echo ""
echo "Press Ctrl+C to stop"
echo ""

# Handle Ctrl+C
trap 'echo ""; echo "Stopping servers..."; kill $WEBSOCKET_PID; rm -f storage/websocket.pid; exit' INT

# Start HTTP server (foreground)
php -S localhost:8000 -t public

# Cleanup on exit
kill $WEBSOCKET_PID 2>/dev/null
rm -f storage/websocket.pid