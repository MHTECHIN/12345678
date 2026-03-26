<?php
session_start();

// Predefined users (username => password)
$valid_users = [
    'user1' => '06042001',
    'user2' => '24042001',
    'user3' => '23092008'
];

// --------------------------------------------------------------------
// SQLite Database Setup (Local server storage, persists forever)
// --------------------------------------------------------------------
function getDB() {
    $dbDir = __DIR__ . '/data';
    $dbPath = $dbDir . '/chat.db';

    // Create data directory if it doesn't exist
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0755, true);
        // Protect directory with .htaccess
        file_put_contents($dbDir . '/.htaccess', "Deny from all\n");
    }

    $db = new SQLite3($dbPath);
    $db->exec("CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sender TEXT NOT NULL,
        recipient TEXT NOT NULL,
        message TEXT NOT NULL,
        timestamp DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    return $db;
}

// --------------------------------------------------------------------
// AJAX Endpoints (Send, receive messages, get recipient list)
// --------------------------------------------------------------------
if (isset($_GET['action']) || isset($_POST['action'])) {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    header('Content-Type: application/json');
    $response = ['success' => false, 'error' => 'Invalid action'];

    // All actions except login require authentication
    if (!isset($_SESSION['user']) && $action !== 'login') {
        echo json_encode(['success' => false, 'error' => 'Not authenticated']);
        exit;
    }

    // Send a new message
    if ($action === 'send_message') {
        $recipient = trim($_POST['recipient'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $sender = $_SESSION['user'];

        if (!$recipient || !$message) {
            $response = ['success' => false, 'error' => 'Recipient and message required'];
        } elseif (!in_array($recipient, array_keys($valid_users))) {
            $response = ['success' => false, 'error' => 'Invalid recipient'];
        } elseif ($recipient === $sender) {
            $response = ['success' => false, 'error' => 'Cannot send message to yourself'];
        } elseif (strlen($message) > 1000) {
            $response = ['success' => false, 'error' => 'Message too long (max 1000 chars)'];
        } else {
            $db = getDB();
            $stmt = $db->prepare("INSERT INTO messages (sender, recipient, message) VALUES (:sender, :recipient, :message)");
            $stmt->bindValue(':sender', $sender, SQLITE3_TEXT);
            $stmt->bindValue(':recipient', $recipient, SQLITE3_TEXT);
            $stmt->bindValue(':message', $message, SQLITE3_TEXT);
            if ($stmt->execute()) {
                $response = ['success' => true];
            } else {
                $response = ['success' => false, 'error' => 'Database error'];
            }
        }
        echo json_encode($response);
        exit;
    }

    // Get conversation history between logged-in user and selected recipient
    if ($action === 'get_messages') {
        $with_user = $_GET['with'] ?? '';
        $current_user = $_SESSION['user'];

        if (!$with_user || !in_array($with_user, array_keys($valid_users))) {
            echo json_encode(['success' => false, 'error' => 'Invalid recipient']);
            exit;
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT sender, recipient, message, timestamp FROM messages 
            WHERE (sender = :user1 AND recipient = :user2) OR (sender = :user2 AND recipient = :user1) 
            ORDER BY timestamp ASC LIMIT 500");
        $stmt->bindValue(':user1', $current_user, SQLITE3_TEXT);
        $stmt->bindValue(':user2', $with_user, SQLITE3_TEXT);
        $result = $stmt->execute();

        $messages = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $messages[] = [
                'sender'    => $row['sender'],
                'recipient' => $row['recipient'],
                'message'   => $row['message'],
                'timestamp' => $row['timestamp']
            ];
        }
        echo json_encode(['success' => true, 'messages' => $messages]);
        exit;
    }

    // Get list of other agents (recipients) for the current user
    if ($action === 'get_recipients') {
        $current = $_SESSION['user'];
        $others = array_diff(array_keys($valid_users), [$current]);
        echo json_encode(['success' => true, 'recipients' => array_values($others)]);
        exit;
    }

    echo json_encode($response);
    exit;
}

// --------------------------------------------------------------------
// Handle Login Form Submission
// --------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    if (isset($valid_users[$username]) && $valid_users[$username] === $password) {
        $_SESSION['user'] = $username;
        session_regenerate_id(true);
        header('Location: index.php');
        exit;
    } else {
        $login_error = "Invalid username or password";
    }
}

// --------------------------------------------------------------------
// Handle Logout
// --------------------------------------------------------------------
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

$logged_in = isset($_SESSION['user']);
$current_user = $logged_in ? $_SESSION['user'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Agent Chat • Secure Direct Messaging</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            background: #f0f2f5;
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 16px;
        }

        /* Chat Container */
        .chat-app {
            max-width: 800px;
            width: 100%;
            height: 95%;
            background: white;
            border-radius: 28px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            transition: all 0.2s ease;
        }

        /* Header */
        .chat-header {
            background: #075e54;
            color: white;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .user-info {
            font-weight: 600;
            font-size: 1rem;
            background: rgba(255, 255, 255, 0.2);
            padding: 6px 14px;
            border-radius: 40px;
            letter-spacing: 0.3px;
        }
        .logout-btn {
            background: #dcf8c5;
            color: #075e54;
            border: none;
            padding: 6px 16px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            font-size: 0.85rem;
            transition: 0.2s;
        }
        .logout-btn:hover {
            background: #c4e6a8;
        }

        /* Recipient selector (mobile friendly) */
        .recipient-selector {
            background: #ffffff;
            padding: 12px 16px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }
        .recipient-btn {
            background: #eef2f6;
            border: none;
            padding: 8px 20px;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            color: #1f2c3e;
        }
        .recipient-btn.active {
            background: #075e54;
            color: white;
            box-shadow: 0 2px 6px rgba(7,94,84,0.3);
        }

        /* Chat History Area */
        .chat-history {
            flex: 1;
            overflow-y: auto;
            padding: 20px 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            background: #e5ddd5;
            background-image: radial-gradient(circle at 10% 30%, rgba(0,0,0,0.02) 2%, transparent 2.5%);
            background-size: 28px 28px;
        }

        /* Message bubbles */
        .message {
            max-width: 80%;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 0.95rem;
            word-break: break-word;
            line-height: 1.4;
            position: relative;
            box-shadow: 0 1px 1px rgba(0,0,0,0.05);
        }
        .message.sent {
            background: #dcf8c5;
            align-self: flex-end;
            border-bottom-right-radius: 6px;
        }
        .message.received {
            background: white;
            align-self: flex-start;
            border-bottom-left-radius: 6px;
        }
        .sender-name {
            font-size: 0.7rem;
            font-weight: 700;
            margin-bottom: 4px;
            color: #075e54;
            letter-spacing: 0.3px;
        }
        .timestamp {
            font-size: 0.65rem;
            color: #7e8c8d;
            text-align: right;
            margin-top: 6px;
        }

        /* Input Area */
        .message-input-area {
            background: #f8f9fa;
            padding: 12px 16px;
            display: flex;
            gap: 10px;
            border-top: 1px solid #e2e6ea;
            align-items: center;
        }
        .message-input-area input {
            flex: 1;
            padding: 12px 18px;
            border: 1px solid #ced4da;
            border-radius: 30px;
            font-size: 1rem;
            outline: none;
            background: white;
            transition: 0.2s;
        }
        .message-input-area input:focus {
            border-color: #075e54;
            box-shadow: 0 0 0 2px rgba(7,94,84,0.2);
        }
        .message-input-area button {
            background: #075e54;
            color: white;
            border: none;
            border-radius: 40px;
            padding: 0 24px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            height: 48px;
            transition: 0.2s;
        }
        .message-input-area button:active {
            transform: scale(0.97);
        }

        /* Login Panel */
        .login-container {
            background: white;
            border-radius: 32px;
            padding: 40px 28px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 12px 28px rgba(0,0,0,0.1);
        }
        .login-container h2 {
            margin-bottom: 28px;
            text-align: center;
            color: #075e54;
            font-weight: 600;
        }
        .login-container input {
            width: 100%;
            padding: 14px 18px;
            margin-bottom: 18px;
            border: 1px solid #cfd9e6;
            border-radius: 48px;
            font-size: 1rem;
            background: #fefefe;
        }
        .login-container button {
            width: 100%;
            background: #075e54;
            color: white;
            border: none;
            padding: 14px;
            border-radius: 48px;
            font-weight: bold;
            font-size: 1rem;
            cursor: pointer;
        }
        .error {
            color: #d9534f;
            margin-bottom: 16px;
            text-align: center;
            font-size: 0.9rem;
        }

        /* Mobile responsiveness */
        @media (max-width: 600px) {
            body {
                padding: 0;
            }
            .chat-app {
                height: 100%;
                border-radius: 0;
            }
            .message {
                max-width: 85%;
            }
            .recipient-btn {
                padding: 6px 16px;
                font-size: 0.85rem;
            }
            .chat-header {
                padding: 12px 16px;
            }
        }

        /* Empty state styling */
        .empty-chat {
            text-align: center;
            color: #6c757d;
            background: rgba(255,255,240,0.7);
            padding: 20px;
            border-radius: 32px;
            margin: 20px;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>

<?php if (!$logged_in): ?>
    <!-- LOGIN SCREEN -->
    <div class="login-container">
        <h2>🔐 Agent Chat</h2>
        <?php if (isset($login_error)): ?>
            <div class="error"><?php echo htmlspecialchars($login_error); ?></div>
        <?php endif; ?>
        <form method="POST">
            <input type="text" name="username" placeholder="Username (user1 / user2 / user3)" required autofocus>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit" name="login">Login →</button>
        </form>
    </div>
<?php else: ?>
    <!-- MAIN CHAT INTERFACE -->
    <div class="chat-app">
        <div class="chat-header">
            <span class="user-info">👤 <?php echo htmlspecialchars($current_user); ?></span>
            <a href="?logout=1" class="logout-btn">🚪 Logout</a>
        </div>
        <div class="recipient-selector" id="recipientSelector"></div>
        <div class="chat-history" id="chatHistory">
            <div class="empty-chat">💬 Select a contact to start chatting</div>
        </div>
        <div class="message-input-area" id="messageInputArea" style="display: none;">
            <input type="text" id="messageInput" placeholder="Type a message..." autocomplete="off">
            <button id="sendBtn">Send</button>
        </div>
    </div>

    <script>
        // Global state
        let currentRecipient = null;
        let pollInterval = null;
        const currentUser = "<?php echo addslashes($current_user); ?>";

        // Fetch list of other agents (recipients)
        async function fetchRecipients() {
            try {
                const resp = await fetch('?action=get_recipients');
                const data = await resp.json();
                if (data.success) {
                    const selector = document.getElementById('recipientSelector');
                    selector.innerHTML = '';
                    
                    if (data.recipients.length === 0) {
                        selector.innerHTML = '<span style="padding: 8px 12px; color:#6c757d;">No other agents available</span>';
                        return;
                    }

                    data.recipients.forEach(recipient => {
                        const btn = document.createElement('button');
                        btn.textContent = `💬 ${recipient}`;
                        btn.classList.add('recipient-btn');
                        if (currentRecipient === recipient) btn.classList.add('active');
                        
                        btn.addEventListener('click', () => {
                            if (currentRecipient === recipient) return;
                            currentRecipient = recipient;
                            // Update active state on buttons
                            document.querySelectorAll('.recipient-btn').forEach(b => b.classList.remove('active'));
                            btn.classList.add('active');
                            // Load conversation
                            loadMessages();
                            // Show input area and focus
                            document.getElementById('messageInputArea').style.display = 'flex';
                            document.getElementById('messageInput').focus();
                        });
                        selector.appendChild(btn);
                    });

                    // Auto-select first recipient if none selected
                    if (!currentRecipient && data.recipients.length > 0) {
                        currentRecipient = data.recipients[0];
                        const firstBtn = document.querySelector('.recipient-btn');
                        if (firstBtn) firstBtn.classList.add('active');
                        document.getElementById('messageInputArea').style.display = 'flex';
                        loadMessages();
                    }
                } else {
                    console.warn("Could not load recipients");
                }
            } catch (err) {
                console.error("Recipient fetch error:", err);
            }
        }

        // Load full conversation history with current recipient
        async function loadMessages() {
            if (!currentRecipient) return;
            
            try {
                const resp = await fetch(`?action=get_messages&with=${encodeURIComponent(currentRecipient)}`);
                const data = await resp.json();
                if (data.success) {
                    const historyDiv = document.getElementById('chatHistory');
                    historyDiv.innerHTML = '';
                    
                    if (!data.messages.length) {
                        historyDiv.innerHTML = `<div class="empty-chat">✨ No messages yet. Say hello to ${currentRecipient}!</div>`;
                    } else {
                        data.messages.forEach(msg => {
                            const isSent = (msg.sender === currentUser);
                            const msgDiv = document.createElement('div');
                            msgDiv.className = `message ${isSent ? 'sent' : 'received'}`;
                            
                            // Show sender name only for received messages
                            if (!isSent) {
                                const nameSpan = document.createElement('div');
                                nameSpan.className = 'sender-name';
                                nameSpan.textContent = msg.sender;
                                msgDiv.appendChild(nameSpan);
                            }
                            
                            const textSpan = document.createElement('div');
                            textSpan.textContent = msg.message;  // safe via textContent
                            msgDiv.appendChild(textSpan);
                            
                            const timeSpan = document.createElement('div');
                            timeSpan.className = 'timestamp';
                            const date = new Date(msg.timestamp);
                            const timeStr = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                            timeSpan.textContent = timeStr;
                            msgDiv.appendChild(timeSpan);
                            
                            historyDiv.appendChild(msgDiv);
                        });
                        // Auto-scroll to bottom
                        historyDiv.scrollTop = historyDiv.scrollHeight;
                    }
                } else {
                    console.error("Failed to load messages");
                }
            } catch (err) {
                console.error("Load messages error:", err);
            }
        }

        // Send message to the selected recipient
        async function sendMessage() {
            const inputField = document.getElementById('messageInput');
            const message = inputField.value.trim();
            if (!message || !currentRecipient) return;
            
            try {
                const formData = new URLSearchParams();
                formData.append('action', 'send_message');
                formData.append('recipient', currentRecipient);
                formData.append('message', message);
                
                const resp = await fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData
                });
                const data = await resp.json();
                if (data.success) {
                    inputField.value = '';
                    loadMessages();  // instantly refresh
                } else {
                    alert('❌ Failed: ' + (data.error || 'Unknown error'));
                }
            } catch (err) {
                alert('Network error. Could not send message.');
            }
        }

        // Polling for new messages (every 2 seconds) -> real-time feel
        function startPolling() {
            if (pollInterval) clearInterval(pollInterval);
            pollInterval = setInterval(() => {
                if (currentRecipient) {
                    loadMessages();
                }
            }, 2000);
        }

        // DOM ready
        document.addEventListener('DOMContentLoaded', () => {
            fetchRecipients();
            startPolling();
            
            const sendBtn = document.getElementById('sendBtn');
            const msgInput = document.getElementById('messageInput');
            
            if (sendBtn) sendBtn.addEventListener('click', sendMessage);
            if (msgInput) {
                msgInput.addEventListener('keypress', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        sendMessage();
                    }
                });
            }
        });
    </script>
<?php endif; ?>
</body>
</html>
