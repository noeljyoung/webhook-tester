#!/bin/bash
# stop.sh - Stop all servers

echo "Stopping Webhook Tester servers..."

# Stop WebSocket server
if [ -f storage/websocket.pid ]; then
    WEBSOCKET_PID=$(cat storage/websocket.pid)
    if ps -p $WEBSOCKET_PID > /dev/null 2>&1; then
        kill $WEBSOCKET_PID
        echo "✓ WebSocket server stopped (PID: $WEBSOCKET_PID)"
    else
        echo "✗ WebSocket server not running"
    fi
    rm -f storage/websocket.pid
else
    echo "✗ No WebSocket PID file found"
fi

# Stop HTTP server (if running via php -S)
HTTP_PID=$(ps aux | grep "[p]hp -S localhost:8000" | awk '{print $2}')
if [ ! -z "$HTTP_PID" ]; then
    kill $HTTP_PID
    echo "✓ HTTP server stopped (PID: $HTTP_PID)"
else
    echo "✗ HTTP server not running"
fi

echo ""
echo "All servers stopped."