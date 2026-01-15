# 🪝 Webhook Tester

A self-hosted, real-time webhook testing and inspection tool. Perfect for debugging webhooks during development without relying on third-party services.

![Version](https://img.shields.io/badge/version-1.0.0-blue)
![PHP](https://img.shields.io/badge/PHP-8.0+-purple)
![License](https://img.shields.io/badge/license-MIT-green)

## 🚀 Quick Start

1. **Install dependencies:**
   ```bash
   composer install
   ```

2. **Make scripts executable:**
   ```bash
   chmod +x start.sh stop.sh test-webhook.sh
   ```

3. **Start servers:**
   ```bash
   ./start.sh
   ```

4. **Open browser:**
   ```
   http://localhost:8000
   ```

5. **Test it:**
   ```bash
   # In another terminal, after creating an endpoint:
   ./test-webhook.sh YOUR_ENDPOINT_ID
   ```

## ✨ Features

- **🔄 Real-time Updates** - See incoming webhooks instantly via WebSocket
- **📋 Request Inspection** - View headers, query params, and body content
- **🎯 Binary Encoding** - Efficient MessagePack encoding for WebSocket messages
- **💾 Persistent Storage** - SQLite database stores request history
- **📊 Request History** - Keep up to 100 requests per endpoint
- **🔗 Shareable URLs** - Generate unique webhook URLs
- **📋 Copy as cURL** - Export requests as cURL commands
- **🎨 Dark Mode UI** - Modern, responsive interface
- **🚀 Self-Contained** - No external dependencies or API keys needed
- **🔒 Privacy-First** - All data stored locally on your server

## 🛠️ Installation

### Requirements

- PHP 8.0 or higher
- Composer
- SQLite extension (usually included with PHP)

### Setup

1. **Clone the repository**
   ```bash
   git clone https://github.com/yourusername/webhook-tester.git
   cd webhook-tester
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```

3. **Create storage directory**
   ```bash
   mkdir -p storage
   chmod 755 storage
   ```

4. **Start the servers**

   **Terminal 1 - HTTP Server:**
   ```bash
   php -S localhost:8000 -t public
   ```

   **Terminal 2 - WebSocket Server:**
   ```bash
   php websocket-server.php
   ```

5. **Open in browser**
   ```
   http://localhost:8000
   ```

## 🚀 Usage

### Basic Usage

1. **Create an Endpoint**
   - Click "Generate Webhook URL"
   - Copy the generated URL

2. **Send Webhooks**
   - Use the generated URL in your webhook configuration
   - Or test with cURL:
     ```bash
     curl -X POST http://localhost:8000/catch/abc123xyz \
       -H "Content-Type: application/json" \
       -d '{"event": "test", "data": {"key": "value"}}'
     ```

3. **View in Real-Time**
   - Requests appear instantly in the dashboard
   - Click any request to see full details

### API Endpoints

#### Create Endpoint
```http
POST /api/create-endpoint
```
**Response:**
```json
{
  "success": true,
  "endpointId": "abc123xyz",
  "url": "http://localhost:8000/catch/abc123xyz"
}
```

#### Get Endpoint Data
```http
GET /api/endpoint/{endpointId}
```
**Response:**
```json
{
  "success": true,
  "stats": {
    "endpoint_id": "abc123xyz",
    "created_at": 1234567890,
    "request_count": 5
  },
  "requests": [...]
}
```

#### Get Request Details
```http
GET /api/request/{requestId}
```

#### Catch Webhook
```http
ANY /catch/{endpointId}
```
Accepts any HTTP method (GET, POST, PUT, DELETE, PATCH, etc.)

## 🏗️ Architecture

```
┌──────────────┐     HTTP      ┌──────────────┐
│   Browser    │◄─────────────►│  PHP Server  │
│              │                │   (port 8000)│
└──────┬───────┘                └──────┬───────┘
       │                               │
       │ WebSocket                     │ SQLite
       │                               │
┌──────▼───────┐                ┌──────▼───────┐
│  WebSocket   │                │   Database   │
│    Server    │                │  (webhooks.db)│
│  (port 8080) │                └──────────────┘
└──────────────┘
```

### Components

- **HTTP Server** (Router.php) - Handles REST API and webhook catching
- **WebSocket Server** (WebhookServer.php) - Real-time push notifications
- **Database** (Database.php) - SQLite storage with automatic schema creation
- **Client** (app.js) - Single-page application with MessagePack encoding

## 🔧 Configuration

### Ports

Edit these files to change default ports:

**HTTP Server:**
```bash
php -S localhost:YOUR_PORT -t public
```

**WebSocket Server:**
```php
// websocket-server.php
$port = 8080; // Change this
```

**Client:**
```javascript
// public/assets/app.js (line ~200)
const wsUrl = `${wsProtocol}//${window.location.hostname}:8080`; // Update port
```

### Database

The SQLite database is automatically created at `storage/webhooks.db`.

**Clean old requests:**
```php
$db = new WebhookTester\Database();
$db->deleteOldRequests(7); // Delete requests older than 7 days
```

## 🐳 Docker Deployment

Create a `Dockerfile`:

```dockerfile
FROM php:8.2-cli

RUN apt-get update && apt-get install -y \
    sqlite3 \
    libsqlite3-dev \
    && docker-php-ext-install pdo_sqlite

WORKDIR /app
COPY . /app

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
RUN composer install --no-dev --optimize-autoloader

EXPOSE 8000 8080

CMD ["sh", "-c", "php websocket-server.php & php -S 0.0.0.0:8000 -t public"]
```

**Build and run:**
```bash
docker build -t webhook-tester .
docker run -p 8000:8000 -p 8080:8080 webhook-tester
```

## 🔒 Production Deployment

### Using Supervisor

**HTTP Server (supervisor config):**
```ini
[program:webhook-http]
command=php -S 0.0.0.0:8000 -t /var/www/webhook-tester/public
directory=/var/www/webhook-tester
autostart=true
autorestart=true
user=www-data
stdout_logfile=/var/log/webhook-http.log
stderr_logfile=/var/log/webhook-http.err.log
```

**WebSocket Server:**
```ini
[program:webhook-ws]
command=php /var/www/webhook-tester/websocket-server.php
directory=/var/www/webhook-tester
autostart=true
autorestart=true
user=www-data
stdout_logfile=/var/log/webhook-ws.log
stderr_logfile=/var/log/webhook-ws.err.log
```

**Apply:**
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start webhook-http webhook-ws
```

### Using Nginx (Reverse Proxy)

```nginx
server {
    listen 80;
    server_name webhooks.yourdomain.com;

    # HTTP requests
    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
    }

    # WebSocket requests
    location /ws {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
    }
}
```

## 📝 Development

### Project Structure
```
webhook-tester/
├── public/
│   ├── index.php          # Main entry point
│   └── assets/
│       ├── app.js         # Client JavaScript
│       └── styles.css     # Styles
├── src/
│   ├── WebhookServer.php  # WebSocket handler
│   ├── Database.php       # SQLite operations
│   └── Router.php         # HTTP routing
├── storage/
│   └── webhooks.db        # SQLite database
├── websocket-server.php   # WebSocket server runner
├── composer.json          # Dependencies
└── README.md
```

### Adding Features

**Add a new API endpoint:**
```php
// src/Router.php
public function handleRequest() {
    // Add your route
    if ($path === '/api/your-endpoint') {
        $this->yourMethod();
    }
}
```

**Add a new WebSocket message type:**
```php
// src/WebhookServer.php
protected function handleMessage($from, $data) {
    switch ($data['type']) {
        case 'your_type':
            $this->handleYourType($from, $data);
            break;
    }
}
```

## 🧪 Testing

### Test with cURL

**Simple POST:**
```bash
curl -X POST http://localhost:8000/catch/YOUR_ENDPOINT_ID \
  -H "Content-Type: application/json" \
  -d '{"test": "data"}'
```

**With headers:**
```bash
curl -X POST http://localhost:8000/catch/YOUR_ENDPOINT_ID \
  -H "Content-Type: application/json" \
  -H "X-Custom-Header: value" \
  -H "Authorization: Bearer token123" \
  -d '{"event": "user.created", "data": {"id": 123}}'
```

**GET with query params:**
```bash
curl "http://localhost:8000/catch/YOUR_ENDPOINT_ID?key1=value1&key2=value2"
```

## 🤝 Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

## 📄 License

MIT License - see LICENSE file for details

## 🙏 Acknowledgments

- Built with [Ratchet](http://socketo.me/) for WebSocket functionality
- Uses [MessagePack](https://msgpack.org/) for efficient binary encoding
- Inspired by RequestBin, Webhook.site, and similar tools

## 📧 Support

For issues and questions, please use the GitHub Issues page.

---

**Made with ❤️ for developers who debug webhooks**