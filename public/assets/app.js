// public/assets/app.js

const { encode, decode } = MessagePack;

class WebhookTester {
    constructor() {
        this.endpointId = null;
        this.ws = null;
        this.requests = [];
        this.selectedRequest = null;

        this.init();
    }

    init() {
        // Check for existing endpoint in URL or localStorage
        const urlParams = new URLSearchParams(window.location.search);
        const endpointFromUrl = urlParams.get('endpoint');

        if (endpointFromUrl) {
            this.endpointId = endpointFromUrl;
            this.loadEndpoint();
        } else {
            const stored = localStorage.getItem('currentEndpoint');
            if (stored) {
                this.endpointId = stored;
                this.loadEndpoint();
            }
        }

        this.setupEventListeners();
    }

    setupEventListeners() {
        // Create endpoint button
        document.getElementById('create-endpoint-btn').addEventListener('click', () => {
            this.createEndpoint();
        });

        // Copy URL button
        document.getElementById('copy-url-btn').addEventListener('click', () => {
            this.copyToClipboard(document.getElementById('endpoint-url').value, 'URL copied!');
        });

        // Close details button
        document.getElementById('close-details-btn').addEventListener('click', () => {
            document.getElementById('details-section').style.display = 'none';
            this.selectedRequest = null;
        });

        // Copy buttons in details
        document.getElementById('copy-headers-btn').addEventListener('click', () => {
            const text = document.getElementById('detail-headers').textContent;
            this.copyToClipboard(text, 'Headers copied!');
        });

        document.getElementById('copy-query-btn').addEventListener('click', () => {
            const text = document.getElementById('detail-query').textContent;
            this.copyToClipboard(text, 'Query params copied!');
        });

        document.getElementById('copy-body-btn').addEventListener('click', () => {
            const text = document.getElementById('detail-body').textContent;
            this.copyToClipboard(text, 'Body copied!');
        });

        document.getElementById('copy-curl-btn').addEventListener('click', () => {
            if (this.selectedRequest) {
                const curl = this.generateCurl(this.selectedRequest);
                this.copyToClipboard(curl, 'cURL command copied!');
            }
        });
    }

    async createEndpoint() {
        try {
            const btn = document.getElementById('create-endpoint-btn');
            btn.disabled = true;
            btn.innerHTML = '<span class="loading"></span> Creating...';

            const response = await fetch('/api/create-endpoint', {
                method: 'POST'
            });

            const data = await response.json();

            if (data.success) {
                this.endpointId = data.endpointId;
                localStorage.setItem('currentEndpoint', this.endpointId);

                // Update URL
                window.history.pushState({}, '', `?endpoint=${this.endpointId}`);

                this.showEndpoint(data.url);
                this.connectWebSocket();
                this.showNotification('Endpoint created successfully!', 'success');
            } else {
                throw new Error(data.error || 'Failed to create endpoint');
            }
        } catch (error) {
            console.error('Error creating endpoint:', error);
            this.showNotification('Failed to create endpoint: ' + error.message, 'error');
        } finally {
            const btn = document.getElementById('create-endpoint-btn');
            btn.disabled = false;
            btn.textContent = 'Generate Webhook URL';
        }
    }

    async loadEndpoint() {
        try {
            const response = await fetch(`/api/endpoint/${this.endpointId}`);
            const data = await response.json();

            if (data.success) {
                const url = `${window.location.origin}/catch/${this.endpointId}`;
                this.showEndpoint(url);

                // Update stats
                this.updateStats(data.stats);

                // Display existing requests
                this.requests = data.requests;
                this.renderRequests();

                // Connect WebSocket
                this.connectWebSocket();
            } else {
                // Endpoint not found, show create section
                document.getElementById('create-section').style.display = 'block';
                localStorage.removeItem('currentEndpoint');
            }
        } catch (error) {
            console.error('Error loading endpoint:', error);
            this.showNotification('Failed to load endpoint', 'error');
        }
    }

    showEndpoint(url) {
        document.getElementById('create-section').style.display = 'none';
        document.getElementById('endpoint-section').style.display = 'block';
        document.getElementById('requests-section').style.display = 'block';

        document.getElementById('endpoint-url').value = url;
    }

    connectWebSocket() {
        const wsProtocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        const wsUrl = `${wsProtocol}//${window.location.hostname}:8080`;

        console.log('Connecting to WebSocket:', wsUrl);

        this.ws = new WebSocket(wsUrl);
        this.ws.binaryType = 'arraybuffer';

        this.ws.onopen = () => {
            console.log('✓ WebSocket connected');
            this.updateConnectionStatus(true);

            // Wait a moment for connection to stabilize
            setTimeout(() => {
                console.log('Subscribing to endpoint:', this.endpointId);

                // Try MessagePack first
                try {
                    const subscription = encode({
                        type: 'subscribe',
                        endpointId: this.endpointId
                    });
                    console.log('Sending binary subscription');
                    this.ws.send(subscription);
                } catch (error) {
                    console.error('MessagePack failed, using JSON:', error);
                    // Fallback to JSON
                    this.ws.send(JSON.stringify({
                        type: 'subscribe',
                        endpointId: this.endpointId
                    }));
                }
            }, 100);
        };

        this.ws.onmessage = (event) => {
            console.log('Message received:', {
                type: typeof event.data,
                isArrayBuffer: event.data instanceof ArrayBuffer,
                isBlob: event.data instanceof Blob,
                length: event.data.byteLength || event.data.length
            });

            if (event.data instanceof ArrayBuffer) {
                try {
                    const data = decode(new Uint8Array(event.data));
                    console.log('✓ Decoded MessagePack:', data);
                    this.handleWebSocketMessage(data);
                } catch (error) {
                    console.error('✗ Failed to decode MessagePack:', error);
                    console.error('Raw bytes:', new Uint8Array(event.data));
                }
            } else if (event.data instanceof Blob) {
                // Handle Blob
                event.data.arrayBuffer().then(buffer => {
                    try {
                        const data = decode(new Uint8Array(buffer));
                        console.log('✓ Decoded MessagePack from Blob:', data);
                        this.handleWebSocketMessage(data);
                    } catch (error) {
                        console.error('✗ Failed to decode Blob:', error);
                    }
                });
            } else if (typeof event.data === 'string') {
                console.log('Received text message:', event.data);
                try {
                    const data = JSON.parse(event.data);
                    console.log('✓ Parsed JSON:', data);
                    this.handleWebSocketMessage(data);
                } catch (error) {
                    console.error('✗ Failed to parse JSON:', error);
                }
            }
        };

        this.ws.onerror = (error) => {
            console.error('WebSocket error:', error);
            this.updateConnectionStatus(false);
        };

        this.ws.onclose = () => {
            console.log('WebSocket disconnected');
            this.updateConnectionStatus(false);

            // Attempt to reconnect after 3 seconds
            setTimeout(() => {
                if (this.endpointId) {
                    this.connectWebSocket();
                }
            }, 3000);
        };
    }

    handleWebSocketMessage(data) {
        console.log('WebSocket message:', data);

        switch (data.type) {
            case 'connected':
                console.log('Connected to WebSocket server');
                break;

            case 'subscribed':
                console.log('Subscribed to endpoint:', data.endpointId);
                this.showNotification('Connected! Waiting for webhooks...', 'info');
                break;

            case 'new_request':
                this.handleNewRequest(data.request);
                break;

            case 'pong':
                console.log('Pong received');
                break;

            case 'error':
                console.error('WebSocket error:', data.message);
                this.showNotification('Error: ' + data.message, 'error');
                break;
        }
    }

    handleNewRequest(request) {
        // Add to beginning of requests array
        this.requests.unshift(request);

        // Keep only last 100 requests
        if (this.requests.length > 100) {
            this.requests = this.requests.slice(0, 100);
        }

        // Update UI
        this.renderRequests();
        this.updateRequestCount();

        // Show notification
        this.showNotification(`New ${request.method} request received!`, 'success');

        // Play sound (optional)
        // this.playNotificationSound();
    }

    renderRequests() {
        const container = document.getElementById('requests-list');

        if (this.requests.length === 0) {
            container.innerHTML = `
                <div class="empty-state">
                    <div class="empty-state-icon">📭</div>
                    <div class="empty-state-text">No requests yet. Send a webhook to your endpoint!</div>
                </div>
            `;
            return;
        }

        container.innerHTML = this.requests.map((request, index) => `
            <div class="request-item ${index === 0 ? 'new' : ''}" onclick="app.showRequestDetails(${request.id})">
                <div class="request-info">
                    <span class="method-badge method-${request.method}">${request.method}</span>
                    <span class="request-time">${this.formatTime(request.received_at)}</span>
                </div>
                <div class="request-preview">
                    ${this.getRequestPreview(request)}
                </div>
            </div>
        `).join('');

        // Remove 'new' class after animation
        setTimeout(() => {
            const newItems = container.querySelectorAll('.request-item.new');
            newItems.forEach(item => item.classList.remove('new'));
        }, 1000);
    }

    getRequestPreview(request) {
        if (request.body) {
            try {
                const json = JSON.parse(request.body);
                const preview = JSON.stringify(json).substring(0, 50);
                return `<span style="color: var(--text-secondary); font-size: 0.875rem;">${preview}...</span>`;
            } catch {
                const preview = request.body.substring(0, 50);
                return `<span style="color: var(--text-secondary); font-size: 0.875rem;">${preview}...</span>`;
            }
        }
        return '<span style="color: var(--text-secondary); font-size: 0.875rem;">Empty body</span>';
    }

    async showRequestDetails(requestId) {
        try {
            const response = await fetch(`/api/request/${requestId}`);
            const data = await response.json();

            if (data.success) {
                this.selectedRequest = data.request;
                this.renderRequestDetails(data.request);
                document.getElementById('details-section').style.display = 'block';

                // Scroll to details
                document.getElementById('details-section').scrollIntoView({ behavior: 'smooth' });
            }
        } catch (error) {
            console.error('Error loading request details:', error);
            this.showNotification('Failed to load request details', 'error');
        }
    }

    renderRequestDetails(request) {
        document.getElementById('detail-method').textContent = request.method;
        document.getElementById('detail-time').textContent = this.formatTime(request.received_at);
        document.getElementById('detail-ip').textContent = request.ip_address;

        // Headers
        const headers = request.headers || {};
        document.getElementById('detail-headers').textContent =
            JSON.stringify(headers, null, 2);

        // Query params
        const queryParams = request.query_params || {};
        document.getElementById('detail-query').textContent =
            Object.keys(queryParams).length > 0
                ? JSON.stringify(queryParams, null, 2)
                : 'No query parameters';

        // Body
        let bodyText = request.body || 'Empty body';
        try {
            const json = JSON.parse(request.body);
            bodyText = JSON.stringify(json, null, 2);
        } catch {
            // Not JSON, display as-is
        }
        document.getElementById('detail-body').textContent = bodyText;
    }

    generateCurl(request) {
        const url = `${window.location.origin}/catch/${this.endpointId}`;
        let curl = `curl -X ${request.method} "${url}"`;

        // Add headers
        const headers = request.headers || {};
        for (const [key, value] of Object.entries(headers)) {
            curl += ` \\\n  -H "${key}: ${value}"`;
        }

        // Add body
        if (request.body) {
            const escapedBody = request.body.replace(/"/g, '\\"');
            curl += ` \\\n  -d "${escapedBody}"`;
        }

        return curl;
    }

    updateStats(stats) {
        if (stats) {
            document.getElementById('request-count').textContent = stats.request_count || 0;

            if (stats.last_request_at) {
                document.getElementById('last-request').textContent =
                    this.formatTime(stats.last_request_at);
            }
        }
    }

    updateRequestCount() {
        document.getElementById('request-count').textContent = this.requests.length;
        document.getElementById('last-request').textContent = 'Just now';
    }

    updateConnectionStatus(connected) {
        const statusEl = document.getElementById('connection-status');
        if (connected) {
            statusEl.textContent = 'Connected';
            statusEl.className = 'stat-value status-connected';
        } else {
            statusEl.textContent = 'Disconnected';
            statusEl.className = 'stat-value status-disconnected';
        }
    }

    formatTime(timestamp) {
        const date = new Date(timestamp * 1000);
        const now = new Date();
        const diffMs = now - date;
        const diffSecs = Math.floor(diffMs / 1000);
        const diffMins = Math.floor(diffSecs / 60);
        const diffHours = Math.floor(diffMins / 60);
        const diffDays = Math.floor(diffHours / 24);

        if (diffSecs < 60) {
            return 'Just now';
        } else if (diffMins < 60) {
            return `${diffMins} minute${diffMins > 1 ? 's' : ''} ago`;
        } else if (diffHours < 24) {
            return `${diffHours} hour${diffHours > 1 ? 's' : ''} ago`;
        } else if (diffDays < 7) {
            return `${diffDays} day${diffDays > 1 ? 's' : ''} ago`;
        } else {
            return date.toLocaleString();
        }
    }

    copyToClipboard(text, message) {
        navigator.clipboard.writeText(text).then(() => {
            this.showNotification(message || 'Copied to clipboard!', 'success');
        }).catch(err => {
            console.error('Failed to copy:', err);
            this.showNotification('Failed to copy to clipboard', 'error');
        });
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification ${type}`;
        notification.textContent = message;

        document.body.appendChild(notification);

        setTimeout(() => {
            notification.style.opacity = '0';
            setTimeout(() => {
                document.body.removeChild(notification);
            }, 300);
        }, 3000);
    }

    playNotificationSound() {
        // Optional: Add a subtle notification sound
        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
        const oscillator = audioContext.createOscillator();
        const gainNode = audioContext.createGain();

        oscillator.connect(gainNode);
        gainNode.connect(audioContext.destination);

        oscillator.frequency.value = 800;
        oscillator.type = 'sine';
        gainNode.gain.value = 0.1;

        oscillator.start();
        oscillator.stop(audioContext.currentTime + 0.1);
    }
}

// Initialize app
const app = new WebhookTester();

// Keep connection alive with periodic pings
setInterval(() => {
    if (app.ws && app.ws.readyState === WebSocket.OPEN) {
        const ping = encode({ type: 'ping' });
        app.ws.send(ping);
    }
}, 30000); // Every 30 seconds