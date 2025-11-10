<?php
// Bot configuration
$bot_token = getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here';
define('BOT_TOKEN', $bot_token);
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('USERS_FILE', 'users.json');
define('ERROR_LOG', 'error.log');
define('WEBHOOK_URL', getenv('RENDER_EXTERNAL_URL') ? getenv('RENDER_EXTERNAL_URL') : 'https://your-app-name.onrender.com');

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND);
    error_log($message);
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
        }
        return json_decode(file_get_contents(USERS_FILE), true) ?: [];
    } catch (Exception $e) {
        logError("Load users failed: " . $e->getMessage());
        return [];
    }
}

function saveUsers($users) {
    try {
        file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        return true;
    } catch (Exception $e) {
        logError("Save users failed: " . $e->getMessage());
        return false;
    }
}

// Message sending with inline keyboard
function sendMessage($chat_id, $text, $keyboard = null) {
    try {
        $params = [
            'chat_id' => $chat_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $params['reply_markup'] = json_encode([
                'inline_keyboard' => $keyboard
            ]);
        }
        
        $url = API_URL . 'sendMessage';
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($params)
            ]
        ];
        $context = stream_context_create($options);
        file_get_contents($url, false, $context);
        return true;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
        return false;
    }
}

// Answer callback query (to remove loading state)
function answerCallbackQuery($callback_query_id, $text = '') {
    try {
        $params = [
            'callback_query_id' => $callback_query_id
        ];
        
        if (!empty($text)) {
            $params['text'] = $text;
        }
        
        $url = API_URL . 'answerCallbackQuery';
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($params)
            ]
        ];
        $context = stream_context_create($options);
        file_get_contents($url, false, $context);
        return true;
    } catch (Exception $e) {
        logError("Answer callback query failed: " . $e->getMessage());
        return false;
    }
}

// Set webhook
function setWebhook() {
    try {
        $url = API_URL . 'setWebhook?url=' . WEBHOOK_URL;
        $result = file_get_contents($url);
        logError("Webhook set: " . $result);
        return $result;
    } catch (Exception $e) {
        logError("Set webhook failed: " . $e->getMessage());
        return false;
    }
}

// Delete webhook
function deleteWebhook() {
    try {
        $url = API_URL . 'deleteWebhook';
        $result = file_get_contents($url);
        logError("Webhook deleted: " . $result);
        return $result;
    } catch (Exception $e) {
        logError("Delete webhook failed: " . $e->getMessage());
        return false;
    }
}

// Get webhook info
function getWebhookInfo() {
    try {
        $url = API_URL . 'getWebhookInfo';
        $result = file_get_contents($url);
        return $result;
    } catch (Exception $e) {
        logError("Get webhook info failed: " . $e->getMessage());
        return false;
    }
}

// Main keyboard
function getMainKeyboard() {
    return [
        [['text' => '💰 Earn', 'callback_data' => 'earn'], ['text' => '💳 Balance', 'callback_data' => 'balance']],
        [['text' => '🏆 Leaderboard', 'callback_data' => 'leaderboard'], ['text' => '👥 Referrals', 'callback_data' => 'referrals']],
        [['text' => '🏧 Withdraw', 'callback_data' => 'withdraw'], ['text' => '❓ Help', 'callback_data' => 'help']]
    ];
}

// Process commands and callbacks
function processUpdate($update) {
    $users = loadUsers();
    
    if (isset($update['message'])) {
        $chat_id = $update['message']['chat']['id'];
        $text = trim($update['message']['text'] ?? '');
        $first_name = $update['message']['chat']['first_name'] ?? 'User';
        
        // Create new user if doesn't exist
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null,
                'first_name' => $first_name,
                'created_at' => time()
            ];
        }
        
        if (strpos($text, '/start') === 0) {
            $parts = explode(' ', $text);
            $ref = $parts[1] ?? null;
            
            if ($ref && !$users[$chat_id]['referred_by']) {
                foreach ($users as $id => $user) {
                    if (isset($user['ref_code']) && $user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals']++;
                        $users[$id]['balance'] += 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        break;
                    }
                }
            }
            
            $msg = "👋 Welcome <b>$first_name</b> to Earning Bot!\n\n";
            $msg .= "💰 <b>Earn points</b> by clicking the Earn button\n";
            $msg .= "👥 <b>Invite friends</b> and get 50 points for each referral\n";
            $msg .= "🏧 <b>Withdraw</b> your earnings when you reach 100 points\n\n";
            $msg .= "Your personal referral code: <code>{$users[$chat_id]['ref_code']}</code>\n\n";
            $msg .= "Use the buttons below to get started!";
            
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        elseif ($text === '/balance') {
            if (isset($users[$chat_id])) {
                $msg = "💳 <b>Your Balance</b>\n";
                $msg .= "Points: <b>{$users[$chat_id]['balance']}</b>\n";
                $msg .= "Referrals: <b>{$users[$chat_id]['referrals']}</b>";
                sendMessage($chat_id, $msg, getMainKeyboard());
            }
        }
        elseif ($text === '/help') {
            $msg = "❓ <b>Help Guide</b>\n\n";
            $msg .= "💰 <b>Earn</b>: Click every 60 seconds to get 10 points\n";
            $msg .= "👥 <b>Referrals</b>: Share your code and get 50 points per friend\n";
            $msg .= "🏆 <b>Leaderboard</b>: Check top earners\n";
            $msg .= "🏧 <b>Withdraw</b>: Minimum 100 points required\n";
            $msg .= "💳 <b>Balance</b>: Check your points and referrals\n\n";
            $msg .= "Use the buttons below to navigate!";
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $callback_query = $update['callback_query'];
        $chat_id = $callback_query['message']['chat']['id'];
        $message_id = $callback_query['message']['message_id'];
        $data = $callback_query['data'];
        $callback_query_id = $callback_query['id'];
        
        // Answer callback query first to remove loading state
        answerCallbackQuery($callback_query_id);
        
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null,
                'first_name' => $callback_query['message']['chat']['first_name'] ?? 'User',
                'created_at' => time()
            ];
        }
        
        switch ($data) {
            case 'earn':
                $time_diff = time() - $users[$chat_id]['last_earn'];
                if ($time_diff < 60) {
                    $remaining = 60 - $time_diff;
                    $msg = "⏳ Please wait <b>$remaining seconds</b> before earning again!";
                } else {
                    $earn = 10;
                    $users[$chat_id]['balance'] += $earn;
                    $users[$chat_id]['last_earn'] = time();
                    $msg = "✅ <b>You earned $earn points!</b>\n";
                    $msg .= "💰 New balance: <b>{$users[$chat_id]['balance']} points</b>";
                }
                break;
                
            case 'balance':
                $msg = "💳 <b>Your Balance</b>\n\n";
                $msg .= "💰 Points: <b>{$users[$chat_id]['balance']}</b>\n";
                $msg .= "👥 Referrals: <b>{$users[$chat_id]['referrals']}</b>\n";
                $msg .= "🔗 Your code: <code>{$users[$chat_id]['ref_code']}</code>";
                break;
                
            case 'leaderboard':
                if (count($users) > 0) {
                    // Create array with user IDs and balances
                    $leaderboard = [];
                    foreach ($users as $id => $user) {
                        $name = isset($user['first_name']) ? $user['first_name'] : "User $id";
                        $leaderboard[$id] = [
                            'name' => $name,
                            'balance' => $user['balance'],
                            'referrals' => $user['referrals']
                        ];
                    }
                    
                    // Sort by balance descending
                    usort($leaderboard, function($a, $b) {
                        return $b['balance'] - $a['balance'];
                    });
                    
                    $msg = "🏆 <b>Top Earners</b>\n\n";
                    $i = 1;
                    foreach (array_slice($leaderboard, 0, 5) as $user) {
                        $medal = $i == 1 ? "🥇" : ($i == 2 ? "🥈" : ($i == 3 ? "🥉" : "🔸"));
                        $msg .= "$medal <b>{$user['name']}</b>\n";
                        $msg .= "   Points: {$user['balance']} | Referrals: {$user['referrals']}\n\n";
                        $i++;
                    }
                } else {
                    $msg = "🏆 <b>Leaderboard</b>\n\n";
                    $msg .= "No users yet! Be the first to earn points!";
                }
                break;
                
            case 'referrals':
                $bot_username = explode(':', BOT_TOKEN)[0];
                $ref_link = "https://t.me/$bot_username?start={$users[$chat_id]['ref_code']}";
                
                $msg = "👥 <b>Referral System</b>\n\n";
                $msg .= "🔗 <b>Your code:</b> <code>{$users[$chat_id]['ref_code']}</code>\n";
                $msg .= "👥 <b>Total referrals:</b> {$users[$chat_id]['referrals']}\n";
                $msg .= "💰 <b>Bonus per referral:</b> 50 points\n\n";
                $msg .= "🔗 <b>Your referral link:</b>\n";
                $msg .= "<code>$ref_link</code>\n\n";
                $msg .= "Share this link with friends and earn 50 points for each friend who joins!";
                break;
                
            case 'withdraw':
                $min = 100;
                $balance = $users[$chat_id]['balance'];
                
                if ($balance < $min) {
                    $needed = $min - $balance;
                    $msg = "🏧 <b>Withdrawal</b>\n\n";
                    $msg .= "❌ <b>Minimum withdrawal:</b> $min points\n";
                    $msg .= "💰 <b>Your balance:</b> $balance points\n";
                    $msg .= "📈 <b>You need:</b> $needed more points\n\n";
                    $msg .= "Keep earning and inviting friends to reach the minimum!";
                } else {
                    $users[$chat_id]['balance'] = 0;
                    $msg = "🎉 <b>Withdrawal Requested!</b>\n\n";
                    $msg .= "💰 <b>Amount:</b> $balance points\n";
                    $msg .= "⏰ <b>Status:</b> Processing\n\n";
                    $msg .= "Our team will process your withdrawal within 24 hours.\n";
                    $msg .= "Thank you for using our bot!";
                    
                    // Log withdrawal request
                    logError("Withdrawal requested: User $chat_id - $balance points");
                }
                break;
                
            case 'help':
                $msg = "❓ <b>Help Guide</b>\n\n";
                $msg .= "💰 <b>Earn</b>: Click every 60 seconds to get 10 points\n";
                $msg .= "👥 <b>Referrals</b>: Share your code and get 50 points per friend\n";
                $msg .= "🏆 <b>Leaderboard</b>: Check top earners\n";
                $msg .= "🏧 <b>Withdraw</b>: Minimum 100 points required\n";
                $msg .= "💳 <b>Balance</b>: Check your points and referrals\n\n";
                $msg .= "Use the buttons below to navigate!";
                break;
                
            default:
                $msg = "❓ Unknown command. Use the buttons below to navigate.";
                break;
        }
        
        // Edit the original message with new content
        try {
            $params = [
                'chat_id' => $chat_id,
                'message_id' => $message_id,
                'text' => $msg,
                'parse_mode' => 'HTML',
                'reply_markup' => json_encode([
                    'inline_keyboard' => getMainKeyboard()
                ])
            ];
            
            $url = API_URL . 'editMessageText';
            $options = [
                'http' => [
                    'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                    'method' => 'POST',
                    'content' => http_build_query($params)
                ]
            ];
            $context = stream_context_create($options);
            file_get_contents($url, false, $context);
        } catch (Exception $e) {
            logError("Edit message failed: " . $e->getMessage());
            // Fallback: send new message
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
    }
    
    saveUsers($users);
}

// Webhook handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    
    if ($update) {
        processUpdate($update);
    }
    
    http_response_code(200);
    echo 'OK';
} else {
    // Handle GET requests for webhook setup and health checks
    if (isset($_GET['action'])) {
        switch ($_GET['action']) {
            case 'setwebhook':
                header('Content-Type: application/json');
                echo setWebhook();
                break;
            case 'deletewebhook':
                header('Content-Type: application/json');
                echo deleteWebhook();
                break;
            case 'webhookinfo':
                header('Content-Type: application/json');
                echo getWebhookInfo();
                break;
            case 'info':
                phpinfo();
                break;
            case 'logs':
                header('Content-Type: text/plain');
                if (file_exists(ERROR_LOG)) {
                    echo file_get_contents(ERROR_LOG);
                } else {
                    echo "No logs found.";
                }
                break;
            case 'users':
                header('Content-Type: application/json');
                $users = loadUsers();
                echo json_encode([
                    'total_users' => count($users),
                    'users' => $users
                ], JSON_PRETTY_PRINT);
                break;
            default:
                echo "Unknown action. Available actions: setwebhook, deletewebhook, webhookinfo, info, logs, users";
                break;
        }
    } else {
        // Default response for GET requests
        echo "<h1>🤖 Telegram Earning Bot</h1>";
        echo "<p>Bot is running successfully!</p>";
        echo "<p><strong>Environment:</strong> " . (getenv('RENDER_EXTERNAL_URL') ? 'Production' : 'Development') . "</p>";
        echo "<p><strong>Webhook URL:</strong> " . WEBHOOK_URL . "</p>";
        echo "<p><strong>Bot Token:</strong> " . (BOT_TOKEN === 'Place_Your_Token_Here' ? 'Not Set' : 'Set') . "</p>";
        
        echo "<h2>📊 Quick Actions:</h2>";
        echo "<ul>";
        echo "<li><a href='?action=setwebhook'>Set Webhook</a></li>";
        echo "<li><a href='?action=deletewebhook'>Delete Webhook</a></li>";
        echo "<li><a href='?action=webhookinfo'>Webhook Info</a></li>";
        echo "<li><a href='?action=logs'>View Logs</a></li>";
        echo "<li><a href='?action=users'>View Users</a></li>";
        echo "</ul>";
        
        echo "<h2>📝 Usage:</h2>";
        echo "<p>1. Set your bot token as environment variable <code>BOT_TOKEN</code></p>";
        echo "<p>2. Visit <code>?action=setwebhook</code> to set up the webhook</p>";
        echo "<p>3. Start chatting with your bot on Telegram!</p>";
    }
}

// Handle exceptions
set_exception_handler(function($exception) {
    logError("Uncaught exception: " . $exception->getMessage());
    http_response_code(500);
    echo "Internal Server Error";
});

// Handle errors
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    logError("Error [$errno]: $errstr in $errfile on line $errline");
    return false;
});

?>