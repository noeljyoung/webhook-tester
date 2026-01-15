#!/bin/bash
# test-webhook.sh - Test your webhook endpoint

if [ -z "$1" ]; then
    echo "Usage: ./test-webhook.sh YOUR_ENDPOINT_ID"
    echo ""
    echo "Example: ./test-webhook.sh abc123xyz"
    exit 1
fi

ENDPOINT_ID=$1
BASE_URL="http://localhost:8000"

echo "Testing webhook endpoint: $ENDPOINT_ID"
echo "=================================="
echo ""

# Test 1: Simple POST with JSON
echo "Test 1: POST with JSON body"
curl -X POST "$BASE_URL/catch/$ENDPOINT_ID" \
  -H "Content-Type: application/json" \
  -d '{"test": "data", "timestamp": '$(date +%s)'}' \
  -w "\nStatus: %{http_code}\n\n"

sleep 1

# Test 2: POST with custom headers
echo "Test 2: POST with custom headers"
curl -X POST "$BASE_URL/catch/$ENDPOINT_ID" \
  -H "Content-Type: application/json" \
  -H "X-Custom-Header: CustomValue" \
  -H "X-Request-ID: $(uuidgen)" \
  -d '{"event": "user.created", "user_id": 123}' \
  -w "\nStatus: %{http_code}\n\n"

sleep 1

# Test 3: GET with query parameters
echo "Test 3: GET with query parameters"
curl -X GET "$BASE_URL/catch/$ENDPOINT_ID?param1=value1&param2=value2&timestamp=$(date +%s)" \
  -w "\nStatus: %{http_code}\n\n"

sleep 1

# Test 4: PUT with form data
echo "Test 4: PUT with form data"
curl -X PUT "$BASE_URL/catch/$ENDPOINT_ID" \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "key1=value1&key2=value2&key3=value3" \
  -w "\nStatus: %{http_code}\n\n"

sleep 1

# Test 5: Large JSON payload
echo "Test 5: Large JSON payload"
curl -X POST "$BASE_URL/catch/$ENDPOINT_ID" \
  -H "Content-Type: application/json" \
  -d '{
    "event": "order.completed",
    "order_id": 789,
    "customer": {
      "id": 456,
      "name": "John Doe",
      "email": "john@example.com"
    },
    "items": [
      {"id": 1, "name": "Product A", "price": 29.99, "qty": 2},
      {"id": 2, "name": "Product B", "price": 49.99, "qty": 1}
    ],
    "total": 109.97,
    "timestamp": '$(date +%s)'
  }' \
  -w "\nStatus: %{http_code}\n\n"

echo "=================================="
echo "All tests completed!"
echo ""
echo "Check your browser to see the requests in real-time."