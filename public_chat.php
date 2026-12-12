<?php
require 'chatbot-admin/config.php';

$id = (int)($_GET['id'] ?? 0);
$token = $_GET['token'] ?? '';

// Verify secure hash token
$expectedToken = hash_hmac('sha256', $id, 'mb_secret_share_key_2026');

if ($id <= 0 || !hash_equals($expectedToken, $token)) {
    die("<div style='font-family:sans-serif;text-align:center;margin-top:50px;color:#555;'><h2>Invalid or expired sharing link</h2><p>This chat cannot be accessed.</p></div>");
}

$stmt = $cbPdo->prepare("SELECT * FROM chatbot_leads WHERE id = ?");
$stmt->execute([$id]);
$lead = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lead) {
    die("<div style='font-family:sans-serif;text-align:center;margin-top:50px;color:#555;'><h2>Chat not found</h2></div>");
}

$chatLog = json_decode($lead['conversation_log'] ?? '[]', true) ?: [];

// If no log, build a summary from fields
if (empty($chatLog) && $lead) {
    $chatLog = [];
    $chatLog[] = ['type'=>'bot','text'=>'Good morning, Welcome to LVP Renewables 😀'];
    $chatLog[] = ['type'=>'bot','text'=>"I'm Emma, here to help with your enquiry"];
    $chatLog[] = ['type'=>'bot','text'=>'Are you interested in any of the following?'];
    if (!empty($lead['path_taken'])) {
        $chatLog[] = ['type'=>'user','text'=> $lead['path_taken']];
    }
    if (!empty($lead['name'])) {
        $chatLog[] = ['type'=>'bot','text'=>"May I have your name, please?"];
        $chatLog[] = ['type'=>'user','text'=> $lead['name']];
    }
    if (!empty($lead['interest'])) {
        $chatLog[] = ['type'=>'bot','text'=>"Which of these would you like a quote for, " . $lead['name'] . "?"];
        $chatLog[] = ['type'=>'user','text'=> $lead['interest']];
    }
    if (!empty($lead['street']) || !empty($lead['eircode'])) { // Fallback for address
        $address = trim(($lead['street'] ?? '') . ' ' . ($lead['eircode'] ?? ''));
        if ($address) {
            $chatLog[] = ['type'=>'bot','text'=>"What is your address and eircode?"];
            $chatLog[] = ['type'=>'user','text'=> $address];
        }
    }
    if (!empty($lead['email'])) {
        $chatLog[] = ['type'=>'bot','text'=>"What's the best email address for you?"];
        $chatLog[] = ['type'=>'user','text'=> $lead['email']];
    }
    if (!empty($lead['phone'])) {
        $chatLog[] = ['type'=>'bot','text'=>"And the best number to reach you on?"];
        $chatLog[] = ['type'=>'user','text'=> $lead['phone']];
    }
    if (!empty($lead['timeline'])) {
        $chatLog[] = ['type'=>'bot','text'=>"When are you interested in implementing this?"];
        $chatLog[] = ['type'=>'user','text'=> $lead['timeline']];
    }
    if (!empty($lead['referral_source'])) {
        $chatLog[] = ['type'=>'bot','text'=>"Where did you hear about us?"];
        $chatLog[] = ['type'=>'user','text'=> $lead['referral_source']];
    }
    $chatLog[] = ['type'=>'bot','text'=>"Thanks for your patience, " . ($lead['name'] ?? '') . ". I've personally delivered your enquiry. A member of the team will be in touch with you shortly. Have a nice day 😃"];
}

$name = htmlspecialchars($lead['name'] ?: 'Guest');
$initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat Transcript - <?= $name ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #ec5e2a;
            --sidebar-dark: #1e2a3a;
            --bg: #f3f4f6;
            --surface: #ffffff;
            --text: #333333;
            --text-muted: #7b8a96;
            --border: #e2e8f0;
            --user-bubble: #ffedd5;
            --bot-bubble: #f0f3f6;
            --panel-bg: #f9fbfc;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            height: 100vh;
            overflow: hidden;
        }
        /* Left Dark Navbar */
        .app-sidebar {
            width: 60px;
            background: linear-gradient(180deg, #1e283d 0%, #151c2a 100%);
            display: flex;
            flex-direction: column;
            align-items: center;
            padding-top: 15px;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 50;
        }
        .app-logo {
            width: 36px; height: 36px;
            background: #ffffff;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            overflow: hidden;
            border: 1px solid var(--border);
        }
        .app-logo img {
            width: 100%; height: 100%; object-fit: contain;
        }

        /* Main Content Layout */
        .main-wrapper {
            flex: 1;
            display: flex;
            padding: 20px 30px;
            gap: 20px;
            background: linear-gradient(to bottom right, #f2f6f9, #e5eaef);
            overflow: hidden;
        }

        /* Chat Panel */
        .chat-panel {
            flex: 1;
            background: var(--surface);
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid var(--border);
        }
        
        .chat-tabs {
            display: flex;
            border-bottom: 1px solid var(--border);
            padding: 0 20px;
            background: var(--surface);
        }
        .tab {
            padding: 16px 20px;
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text-muted);
            cursor: pointer;
            border-bottom: 3px solid transparent;
        }
        .tab.active {
            color: #1a2b49;
            border-bottom-color: var(--primary);
        }

        .chat-body {
            flex: 1;
            padding: 25px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .msg {
            display: flex;
            gap: 15px;
            max-width: 80%;
            align-items: flex-start;
        }
        .msg-bot { align-self: flex-start; }
        .msg-user { align-self: flex-end; flex-direction: row-reverse; }

        .avatar {
            width: 40px; height: 40px;
            border-radius: 50%;
            background: #ffffff;
            overflow: hidden;
            flex-shrink: 0;
            border: 1px solid var(--border);
        }
        .avatar img { width: 100%; height: 100%; object-fit: contain; }

        .bubble {
            padding: 14px 18px;
            font-size: 0.95rem;
            line-height: 1.5;
            border-radius: 12px;
            color: var(--text);
            box-shadow: 0 1px 2px rgba(0,0,0,0.02);
        }
        .msg-bot .bubble {
            background: var(--bot-bubble);
            border-top-left-radius: 4px;
        }
        .msg-user .bubble {
            background: var(--user-bubble);
            border-bottom-right-radius: 4px;
        }

        /* Right Panel */
        .right-panel {
            width: 360px;
            display: flex;
            flex-direction: column;
            gap: 20px;
            overflow-y: auto;
        }

        .card {
            background: var(--surface);
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            border: 1px solid var(--border);
            overflow: hidden;
        }

        .card-header-teal {
            background: var(--primary);
            color: white;
            padding: 16px 20px;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .info-list {
            list-style: none; padding: 0; margin: 0;
        }
        .info-item {
            display: flex; justify-content: space-between; align-items: center;
            padding: 14px 20px;
            border-bottom: 1px solid var(--border);
            font-size: 0.9rem;
            background: var(--panel-bg);
        }
        .info-item:last-child { border-bottom: none; }
        .info-label { color: var(--text-muted); }
        .info-val { font-weight: 500; color: var(--text); display: flex; align-items: center; gap: 8px; }
        
        .badge {
            background: #8b95a5; color: white;
            border-radius: 50%; width: 24px; height: 24px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.7rem; font-weight: bold;
        }

        .accordion {
            border-top: 1px solid var(--border);
        }
        .acc-header {
            padding: 16px 20px;
            display: flex; align-items: center; gap: 10px;
            font-weight: 600; font-size: 0.95rem; color: #1a2b49;
            cursor: pointer;
        }
        .acc-header i { color: var(--primary); font-size: 1.1rem; transition: 0.2s; }
        
        .acc-body {
            padding: 0 20px 20px 45px;
            display: flex; flex-direction: column; gap: 12px;
        }
        .acc-row {
            display: flex; align-items: center; gap: 12px;
            font-size: 0.9rem; color: var(--text);
        }
        .acc-row i { color: var(--text-muted); font-size: 1.1rem; width: 20px; text-align: center; }
        .acc-row a { color: var(--primary); text-decoration: none; }
        .acc-row a:hover { text-decoration: underline; }

        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>
    <!-- Preconnect for Cloudinary -->
    <link rel="preconnect" href="https://res.cloudinary.com">
<!-- Favicons -->
    <link rel="icon" type="image/x-icon" href="favicon.ico?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="favicon-16x16.png?v=2">
    <link rel="icon" type="image/png" sizes="32x32" href="favicon-32x32.png?v=2">
    <link rel="icon" type="image/png" sizes="48x48" href="favicon-48x48.png?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png?v=2">
</head>
<body>

    <!-- Dark Sidebar -->
    <div class="app-sidebar">
        <div class="app-logo">
            <img src="assets/images/lvp_logo.png" alt="LVP Logo">
        </div>
    </div>

    <!-- Main Wrapper -->
    <div class="main-wrapper">
        
        <!-- Chat Panel -->
        <div class="chat-panel">
            <div class="chat-tabs">
                <div class="tab active">Conversation</div>
                <div class="tab">Activity</div>
            </div>
            
            <div class="chat-body">
                <?php if (empty($chatLog)): ?>
                    <div style="text-align:center;color:var(--text-muted);margin-top:20px;">No conversation history recorded.</div>
                <?php else: ?>
                    <?php foreach ($chatLog as $c): 
                        $sender = $c['type'] ?? $c['sender'] ?? 'bot';
                        $text   = $c['text'] ?? $c['message'] ?? '';
                    ?>
                    <div class="msg <?= $sender === 'user' ? 'msg-user' : 'msg-bot' ?>">
                        <?php if ($sender === 'bot'): ?>
                        <div class="avatar">
                            <img src="assets/images/lvp_logo.png" alt="Bot Avatar">
                        </div>
                        <?php endif; ?>
                        
                        <div class="bubble"><?= nl2br(htmlspecialchars($text)) ?></div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Detail Panel -->
        <div class="right-panel">
            
            <div class="card">
                <div class="card-header-teal">
                    <?= $name ?>
                </div>
                <ul class="info-list">
                    <li class="info-item">
                        <span class="info-label">Assigned to</span>
                        <span class="info-val"><div class="badge">EE</div> Enquiry Email</span>
                    </li>
                    <li class="info-item">
                        <span class="info-label">Pipeline</span>
                        <span class="info-val">LVP Renewables Pipeline</span>
                    </li>
                    <li class="info-item">
                        <span class="info-label">Stage</span>
                        <span class="info-val"><?= htmlspecialchars($lead['stage'] ?? 'New Enquiries') ?></span>
                    </li>
                    <li class="info-item">
                        <span class="info-label">Estimated Close Date</span>
                        <span class="info-val">-</span>
                    </li>
                    <li class="info-item">
                        <span class="info-label">Value</span>
                        <span class="info-val" style="font-weight:700;">€<?= number_format($lead['deal_value'] ?? 0) ?></span>
                    </li>
                </ul>
            </div>

            <div class="card">
                <div class="accordion">
                    <div class="acc-header">
                        <i class="fa-solid fa-chevron-down"></i> Contact Details
                    </div>
                    <div class="acc-body">
                        <div class="acc-row">
                            <i class="fa-solid fa-phone"></i>
                            <a href="tel:<?= htmlspecialchars($lead['phone'] ?? '') ?>"><?= htmlspecialchars($lead['phone'] ?: '-') ?></a>
                        </div>
                        <div class="acc-row">
                            <i class="fa-regular fa-envelope"></i>
                            <a href="mailto:<?= htmlspecialchars($lead['email'] ?? '') ?>"><?= htmlspecialchars($lead['email'] ?: '-') ?></a>
                        </div>
                        <div class="acc-row">
                            <i class="fa-solid fa-briefcase"></i>
                            <span><?= htmlspecialchars($lead['company_name'] ?: '-') ?></span>
                        </div>
                    </div>
                </div>

                <div class="accordion">
                    <div class="acc-header">
                        <i class="fa-solid fa-chevron-down"></i> Enquiry Details
                    </div>
                    <div class="acc-body">
                        <div class="acc-row">
                            <i class="fa-solid fa-tag"></i>
                            <span><?= htmlspecialchars($lead['path_taken'] ?: 'Enquiry') ?></span>
                        </div>
                        <div class="acc-row">
                            <i class="fa-solid fa-robot"></i>
                            <span>LVP Renewables bot</span>
                        </div>
                        <div class="acc-row">
                            <i class="fa-regular fa-calendar"></i>
                            <span><?= date('M jS Y, g:i a', strtotime($lead['created_at'])) ?></span>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

</body>
</html>
