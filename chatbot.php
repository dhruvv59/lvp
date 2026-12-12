<?php
// Prevent direct access to the chatbot page outside of the widget
if (!isset($_GET['widget']) || $_GET['widget'] !== '1') {
    header('Location: /');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <!-- CSP: Block all external scripts, allow only self and inline scripts -->
    <meta http-equiv="Content-Security-Policy" content="script-src 'self' 'unsafe-inline'; object-src 'none';">
    <title>LVP Renewables Chat</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap');

        :root {
            --header-bg: #40bdf5; /* Bright Sky Blue from image */
            --bg-chat: #e8eaed; /* Light grey background */
            --bot-bubble: #ffffff;
            --user-bubble: #40bdf5;
            --text-main: #333333;
            --text-user: #ffffff;
            --border-color: #e0e0e0;
            --avatar-url: url('assets/images/bot.png'); /* Bot Avatar */
        }

        body {
            font-family: 'proxima-nova', sans-serif;
            font-weight: 600;
            margin: 0;
            padding: 0;
            background-color: #f3f4f6;
            background-size: cover;
            background-position: center;
            
            /* Fix for Mobile Viewport */
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            
            display: flex;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
            overflow: hidden;
        }

        .chat-widget {
            display: flex;
            flex-direction: column;
            width: 100%;
            max-width: 380px; /* Force widget width */
            height: 100%;
            max-height: 650px; /* Force widget height */
            background-color: var(--bg-chat);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            position: relative;
            border-radius: 12px;
            /* Removed overflow: hidden so badge can hang below */
        }

        /* --- HEADER --- */
        .chat-header {
            background: var(--header-bg);
            color: white;
            padding: 10px 14px; /* Reduced header padding */
            display: flex;
            align-items: center;
            justify-content: space-between;
            z-index: 100;
            position: relative; /* Make z-index work */
            flex-shrink: 0; /* Prevent header from shrinking */
            border-radius: 12px 12px 0 0;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-avatar {
            width: 28px; /* Reduced avatar size */
            height: 28px;
            border-radius: 50%;
            background-image: var(--avatar-url);
            background-size: cover;
            background-position: center;
            border: 2px solid white;
        }

        .chat-header h3 {
            margin: 0;
            font-size: 15px; /* Slightly smaller header font */
            font-weight: 600;
            line-height: 18px;
        }

        .close-btn {
            background: none;
            border: none;
            color: white;
            cursor: pointer;
            font-size: 24px;
            opacity: 0.9;
            transition: opacity 0.2s;
            line-height: 1;
            padding: 0;
        }

        .close-btn:hover {
            opacity: 1;
        }

        /* --- REFRESH BUTTON --- */
        .refresh-btn {
            position: absolute;
            top: 55px; /* Adjust slightly due to smaller header */
            right: 12px; /* Pull in closer to edge */
            width: 28px; /* Smaller refresh button */
            height: 28px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            cursor: pointer;
            z-index: 5;
            color: #f59e0b; /* orange icon */
            font-size: 14px;
            border: none;
        }
        .refresh-btn svg {
            width: 16px;
            height: 16px;
            fill: currentColor;
        }

        /* --- CHAT AREA --- */
        .chat-container {
            flex: 1;
            padding: 20px 16px 80px 16px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 8px; /* Reduced gap between messages */
            scroll-behavior: smooth;
        }

        /* Message Rows */
        .msg-row {
            display: flex;
            gap: 10px;
            max-width: 90%;
            animation: fadeIn 0.3s ease-out;
            align-items: flex-start;
        }

        .msg-row.bot {
            align-self: flex-start;
        }

        .msg-row.user {
            align-self: flex-end;
            flex-direction: row-reverse;
        }

        .msg-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background-image: var(--avatar-url);
            background-size: cover;
            background-position: center;
            flex-shrink: 0;
            margin-top: 0;
            box-shadow: 0 1px 3px rgba(0,0,0,0.15);
            border: 2px solid white;
        }

        .msg-row.user .msg-avatar {
            display: none; /* User doesn't have an avatar in this UI */
        }

        .message-group {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .msg-row.bot .message-group {
            align-items: flex-start;
        }
        .msg-row.user .message-group {
            align-items: flex-end;
        }

        .message {
            padding: 10px 14px; /* Reduced padding */
            font-size: 14.5px; /* Slightly smaller text */
            font-weight: 500;
            line-height: 1.4;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            position: relative;
        }

        /* Bot Bubbles */
        .msg-row.bot .message {
            background-color: var(--bot-bubble);
            color: var(--text-main);
            border-radius: 0 16px 16px 16px;
        }
        
        .msg-row.bot .message::before {
            content: '';
            position: absolute;
            left: -10px;
            top: 0;
            width: 10px;
            height: 16px;
            background-image: url("data:image/svg+xml,%3Csvg width='10' height='16' viewBox='0 0 10 16' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M10 0H0C0 0 7.5 1 10 16V0Z' fill='%23ffffff'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
        }

        /* User Bubbles */
        .msg-row.user .message {
            background-color: var(--user-bubble);
            color: var(--text-user);
            border-radius: 16px 0 16px 16px;
        }
        
        .msg-row.user .message::after {
            content: '';
            position: absolute;
            right: -10px;
            top: 0;
            width: 10px;
            height: 16px;
            background-image: url("data:image/svg+xml,%3Csvg width='10' height='16' viewBox='0 0 10 16' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M0 0H10C10 0 2.5 1 0 16V0Z' fill='%2340bdf5'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
        }

        /* --- TYPING INDICATOR --- */
        .typing-row {
            display: none;
            gap: 10px;
            align-items: flex-start;
            margin-top: 4px;
        }
        .typing-bubble {
            background: var(--bot-bubble);
            padding: 12px 16px;
            border-radius: 20px 20px 20px 4px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            display: flex;
            gap: 4px;
            align-items: center;
            height: 40px;
            box-sizing: border-box;
        }
        .typing-bubble span {
            width: 6px;
            height: 6px;
            background: #cbd5e1;
            border-radius: 50%;
            animation: bounce 1.4s infinite ease-in-out both;
        }
        .typing-bubble span:nth-child(1) { animation-delay: -0.32s; }
        .typing-bubble span:nth-child(2) { animation-delay: -0.16s; }

        /* --- OPTIONS --- */
        .options-wrapper {
            padding-left: 46px; /* Align with bot bubbles */
            width: 100%;
            box-sizing: border-box;
            margin-top: 4px;
        }

        .options-container {
            display: flex;
            flex-direction: column;
            gap: 8px;
            background: white;
            border-radius: 12px;
            padding: 12px;
            box-shadow: 0 6px 20px rgba(0,0,0,0.08); /* Stronger shadow matching screenshot */
            width: 100%;
            box-sizing: border-box;
        }

        .option-btn {
            background: white;
            border: 1px solid #e2e8f0; /* Darker border matching screenshot */
            color: var(--text-main);
            padding: 8px 12px; /* Tighter padding */
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px; /* Smaller font */
            font-weight: 600;
            line-height: 1.2;
            transition: all 0.2s;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.03); /* Subtle button depth */
            animation: fadeIn 0.3s ease-out;
        }

        .option-btn:hover {
            border-color: #cbd5e1;
            background-color: #f8fafc;
        }

        .option-circle {
            width: 16px; /* Smaller circle */
            height: 16px;
            border-radius: 50%;
            border: 2px solid #111; /* Thicker and darker circle */
            flex-shrink: 0;
            display: inline-block;
        }

        .option-btn.link-btn {
            text-decoration: none;
        }

        /* --- INPUT AREA --- */
        .chat-input-wrapper {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            background: white;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 -4px 15px rgba(0,0,0,0.06);
            z-index: 10;
        }

        .chat-input-container {
            display: flex;
            padding: 8px 12px; /* Tighter input padding */
            align-items: center;
        }

        .chat-input {
            flex: 1;
            padding: 10px 12px;
            border: none;
            outline: none;
            font-size: 16px; /* 16px is required to prevent iOS Safari auto-zoom */
            font-family: inherit;
            color: var(--text-main);
            background: transparent;
        }
        
        .chat-input:disabled {
            background: transparent;
        }

        .send-btn {
            background: #e2e8f0;
            color: white;
            border: none;
            width: 32px; /* Smaller send button */
            height: 32px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
        }

        .send-btn.active {
            background: var(--header-bg);
        }

        .send-btn svg {
            width: 18px;
            height: 18px;
            fill: white;
            transform: translateX(1px); /* optical alignment */
        }

        /* --- FOOTER BADGE --- */
        .bot-badge {
            position: absolute;
            bottom: -22px;
            left: 16px;
            background: white;
            padding: 4px 12px;
            border-radius: 0 0 8px 8px;
            font-size: 11px;
            color: #0284c7;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 4px;
            font-weight: 600;
            z-index: 9;
        }
        .bot-badge span {
            color: #f59e0b; /* lightning bolt color */
        }

        /* --- NUMBER WIDGET --- */
        .number-widget {
            background: white;
            border-radius: 12px;
            padding: 15px;
            margin-top: 5px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border: 1px solid #eee;
            width: 100%;
            max-width: 250px;
        }
        .number-widget-header {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            font-weight: 700;
            color: #111;
            margin-bottom: 15px;
        }
        .number-widget-controls {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .number-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 1px solid #ddd;
            background: white;
            color: #f59e0b;
            font-size: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            user-select: none;
            transition: 0.2s;
        }
        .number-btn:active { background: #f0f0f0; }
        .number-input {
            width: 80px;
            height: 40px;
            text-align: center;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
            font-weight: 600;
            color: #111;
        }
        .number-widget-hint {
            font-size: 10px;
            text-align: center;
            color: #666;
            margin-bottom: 15px;
        }
        .number-continue-btn {
            width: 100%;
            background: #f59e0b;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 6px;
            font-weight: 700;
            cursor: pointer;
            font-size: 14px;
            transition: 0.2s;
        }
        .number-continue-btn:hover { background: #e08c0a; }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(5px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes bounce {
            0%, 80%, 100% { transform: scale(0); }
            40% { transform: scale(1); }
        }
    </style>
<!-- Favicons -->
    <link rel="icon" type="image/x-icon" href="favicon.ico?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="favicon-16x16.png?v=2">
    <link rel="icon" type="image/png" sizes="32x32" href="favicon-32x32.png?v=2">
    <link rel="icon" type="image/png" sizes="48x48" href="favicon-48x48.png?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png?v=2">
</head>
<body>

    <div class="chat-widget">
        
        <!-- Header -->
        <div class="chat-header">
            <div class="header-left">
                <div class="header-avatar"></div>
                <h3>LVP Renewables</h3>
            </div>
            <button class="close-btn" onclick="closeWidget()" title="Close chat">&times;</button>
        </div>

        <!-- Refresh Button -->
        <button class="refresh-btn" onclick="resetChat(); go('init');" title="Restart Chat">
            <svg viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
        </button>

        <!-- Chat Area -->
        <div class="chat-container" id="chatBox">
            <!-- Messages dynamically inserted here -->
        </div>

        <!-- Typing Indicator (Hidden by default) -->
        <div class="typing-row" id="typingIndicator">
            <div class="msg-avatar"></div>
            <div class="typing-bubble">
                <span></span><span></span><span></span>
            </div>
        </div>

        <!-- Input Area -->
        <div class="chat-input-wrapper">
            <form class="chat-input-container" id="chatForm">
                <input type="text" class="chat-input" id="userInput" placeholder="Choose Option" disabled autocomplete="off">
                <button type="submit" class="send-btn" id="sendBtn" disabled>
                    <!-- Paper plane icon -->
                    <svg viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                </button>
            </form>
            
        </div>

    </div>

    <style>
        /* Widget maintains its shape inside the iframe */
        html, body {
            background-color: transparent !important;
        }
    </style>

    <script>
        const chatBox = document.getElementById('chatBox');
        const chatForm = document.getElementById('chatForm');
        const userInput = document.getElementById('userInput');
        const sendBtn = document.getElementById('sendBtn');
        const typingIndicator = document.getElementById('typingIndicator');

        // Global State
        const urlParams = new URLSearchParams(window.location.search);
        let currentStepId = 'init';
        let isSubmitted = false; // Track if lead is already submitted
        let leadData = {
            path_taken: '', name: '', email: '', phone: '', address: '',
            interest: '', power_usage: '', timeline: '', message: '',
            referral_source: '', conversation_log: [],
            enquiry_url: urlParams.get('e_url') || '',
            referrer_url: urlParams.get('r_url') || ''
        };

        const sleep = ms => new Promise(r => setTimeout(r, ms));
        const parseText = (text) => text.replace('{name}', leadData.name || 'there');

        // Flow Definition
        const flow = {
            init: {
                messages: [
                    "Good afternoon, Welcome to LVP Renewables",
                    "I'm Emma, here to help with your enquiry",
                    "Are you interested in any of the following?"
                ],
                options: [
                    { label: "Get a Quote", action: () => { leadData.path_taken = 'Get a Quote'; go('path1_name'); } },
                    { label: "Book a Consultation", action: () => { leadData.path_taken = 'Book Consultation'; go('path2_link'); } },
                    { label: "Send a General Enquiry", action: () => { leadData.path_taken = 'General Enquiry'; go('path3_name'); } }
                ]
            },

            // === PATH 1 ===
            path1_name: {
                messages: ["I'd be happy to assist 😃", "May I have your name, please?"],
                input: { type: 'text', field: 'name', next: 'path1_interest' }
            },
            path1_interest: {
                messages: ["Which of these would you like a quote for, {name}?"],
                options: [
                    { label: "Solar panels for hot water", action: () => { leadData.interest = "Solar panels for hot water"; go('path1_hotwater_people'); } },
                    { label: "Solar panels for free electricity", action: () => { leadData.interest = "Solar panels for free electricity"; go('path1_power'); } }
                ]
            },
            
            // --- Hot Water Specific Path ---
            path1_hotwater_people: {
                messages: ["How many people are currently living in the house?"],
                customWidget: 'number',
                field: 'people_in_house',
                next: 'path1_hotwater_stove'
            },
            path1_hotwater_stove: {
                messages: ["Does your house have a stove?"],
                options: [
                    { label: "Yes", action: () => { leadData.has_stove = "Yes"; go('path1_hotwater_stove_heat'); } },
                    { label: "No", action: () => { leadData.has_stove = "No"; go('path1_address'); } }
                ]
            },
            path1_hotwater_stove_heat: {
                messages: ["Does it heat your water?"],
                options: [
                    { label: "Yes", action: () => { leadData.stove_heats_water = "Yes"; go('path1_address'); } },
                    { label: "No", action: () => { leadData.stove_heats_water = "No"; go('path1_address'); } }
                ]
            },
            
            // --- Free Electricity Specific Path ---
            path1_power: {
                messages: ["Do you have a rough idea of how many Kilowatts of electricity you're using per month?"],
                options: [
                    { label: "Under 500Kwh", action: () => { leadData.power_usage = "Under 500Kwh"; go('path1_address'); } },
                    { label: "Over 500Kwh", action: () => { leadData.power_usage = "Over 500Kwh"; go('path1_address'); } },
                    { label: "No idea", action: () => { leadData.power_usage = "No idea"; go('path1_address'); } }
                ]
            },
            path1_address: {
                messages: ["What is your address and eircode?"],
                input: { type: 'text', field: 'address', next: 'path1_email' }
            },
            path1_email: {
                messages: ["What's the best email address for you, {name}?"],
                input: { type: 'email', field: 'email', next: 'path1_phone' }
            },
            path1_phone: {
                messages: ["and the best number to reach you on?"],
                input: { type: 'tel', field: 'phone', next: 'path1_timeline' }
            },
            path1_timeline: {
                messages: ["When are you interested in implementing this?"],
                options: [
                    { label: "Immediately", action: () => { leadData.timeline = "Immediately"; go('common_referral'); } },
                    { label: "Less than 3 months", action: () => { leadData.timeline = "Less than 3 months"; go('common_referral'); } },
                    { label: "More than 3 months", action: () => { leadData.timeline = "More than 3 months"; go('common_referral'); } },
                    { label: "Just looking for information", action: () => { leadData.timeline = "Just looking for information"; go('common_referral'); } }
                ]
            },

            // === PATH 2 ===
            path2_link: {
                messages: ["Thanks, Tap/click the link below to book your free consultation call with one of our team 👇"],
                options: [
                    { label: "Click Here", isLink: true, href: "https://bookings.cloud.microsoft/book/LVPLVPRenewablesAppointment@lvprenewables.ie/", action: () => go('path2_continue') }
                ]
            },
            path2_continue: {
                messages: ["How would you like to continue your enquiry?"],
                options: [
                    { label: "Send an Enquiry", action: () => { leadData.path_taken = 'Get a Quote'; go('path1_name'); } },
                    { label: "Close chat", action: () => go('path2_end') }
                ]
            },
            path2_end: {
                messages: [
                    "Thanks for your patience, I've personally delivered your enquiry.",
                    "A member of the team will be in touch with you shortly.",
                    "Have a nice day 😃"
                ],
                options: [
                    { label: "Start Over", action: () => { resetChat(); go('init'); } }
                ]
            },

            // === PATH 3 ===
            path3_name: {
                messages: ["I'd be happy to assist 😃", "May I have your name, please?"],
                input: { type: 'text', field: 'name', next: 'path3_message' }
            },
            path3_message: {
                messages: ["Please leave the team your enquiry in the box below 👇"],
                input: { type: 'text', field: 'message', next: 'path3_email' }
            },
            path3_email: {
                messages: ["What's the best email address for you, {name}?"],
                input: { type: 'email', field: 'email', next: 'path3_phone' }
            },
            path3_phone: {
                messages: ["and the best number to reach you on?"],
                input: { type: 'tel', field: 'phone', next: 'path3_consultation' }
            },
            path3_consultation: {
                messages: ["Would you like to book a free consultation?"],
                options: [
                    { label: "Yes, please", action: () => go('common_referral') },
                    { label: "No, thanks", action: () => go('common_referral') }
                ]
            },

            // === COMMON ===
            common_referral: {
                messages: ["Before you go...", "Where did you hear about us?"],
                input: { type: 'text', field: 'referral_source', next: 'common_submit' }
            },
            common_submit: {
                messages: [
                    "Thanks for your patience, {name}.",
                    "I've personally delivered your enquiry. A member of the team will be in touch with you shortly.",
                    "Have a nice day 😃"
                ],
                action: submitLeadData,
                options: [
                    { label: "Start Over", action: () => { resetChat(); go('init'); } }
                ]
            }
        };

        // ------------------ UI Helpers ------------------ //
        function scrollToBottom() {
            chatBox.scrollTop = chatBox.scrollHeight;
        }

        async function showTyping(ms = 800) {
            chatBox.appendChild(typingIndicator);
            typingIndicator.style.display = 'flex';
            scrollToBottom();
            await sleep(ms);
            typingIndicator.style.display = 'none';
        }

        function addUserMessage(text) {
            // Remove previous options
            const oldOptions = document.querySelectorAll('.options-container');
            oldOptions.forEach(opt => opt.style.display = 'none');

            const row = document.createElement('div');
            row.className = 'msg-row user';
            
            const group = document.createElement('div');
            group.className = 'message-group';
            group.innerHTML = `<div class="message">${text}</div>`;
            
            row.appendChild(group);
            chatBox.appendChild(row);
            scrollToBottom();

            leadData.conversation_log.push({ sender: 'user', message: text, timestamp: new Date().toISOString() });
        }

        async function addBotMessages(messages) {
            for (let i = 0; i < messages.length; i++) {
                const msg = messages[i];
                await showTyping(600 + (msg.length * 10)); // Dynamic typing
                
                const row = document.createElement('div');
                row.className = 'msg-row bot';
                
                const avatar = document.createElement('div');
                avatar.className = 'msg-avatar';
                
                const parsedMsg = parseText(msg);
                const div = document.createElement('div');
                div.className = 'message';
                div.innerHTML = parsedMsg;
                
                row.appendChild(avatar);
                row.appendChild(div);
                chatBox.appendChild(row);
                
                leadData.conversation_log.push({ sender: 'bot', message: parsedMsg, timestamp: new Date().toISOString() });
                scrollToBottom();
            }
        }

        // ------------------ Input Handling ------------------ //
        userInput.addEventListener('input', function() {
            if(this.value.trim().length > 0) {
                sendBtn.classList.add('active');
            } else {
                sendBtn.classList.remove('active');
            }
        });

        chatForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const val = userInput.value.trim();
            if (!val) return;

            const step = flow[currentStepId];
            if (step.input) {
                // Validate email format
                if (step.input.type === 'email') {
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailRegex.test(val)) {
                        addUserMessage(val);
                        setTimeout(() => {
                            addBotMessages(["Please enter a valid email address."]);
                        }, 400);
                        userInput.value = '';
                        sendBtn.classList.remove('active');
                        return; // Stop here and let them try again
                    }
                }

                // Validate phone format
                if (step.input.type === 'tel') {
                    const digitsOnly = val.replace(/\D/g, '');
                    if (digitsOnly.length < 5 || digitsOnly.length > 15) {
                        addUserMessage(val);
                        setTimeout(() => {
                            addBotMessages(["Please enter a valid phone number."]);
                        }, 400);
                        userInput.value = '';
                        sendBtn.classList.remove('active');
                        return; // Stop here and let them try again
                    }
                }

                leadData[step.input.field] = val;
                addUserMessage(val);
                userInput.value = '';
                sendBtn.classList.remove('active');
                go(step.input.next);
            }
        });

        // ------------------ Core Engine ------------------ //
        async function go(stepId) {
            currentStepId = stepId;
            const step = flow[stepId];

            userInput.disabled = true;
            sendBtn.disabled = true;
            userInput.placeholder = "Please wait...";

            if (step.messages && step.messages.length > 0) {
                await addBotMessages(step.messages);
            }

            if (step.action) step.action();

            if (step.options) {
                userInput.placeholder = "Choose Option";
                
                const optWrapper = document.createElement('div');
                optWrapper.className = 'options-wrapper';
                
                const optContainer = document.createElement('div');
                optContainer.className = 'options-container';
                optWrapper.appendChild(optContainer);
                
                step.options.forEach(opt => {
                    const btn = document.createElement(opt.isLink ? 'a' : 'button');
                    btn.className = 'option-btn' + (opt.isLink ? ' link-btn' : '');
                    
                    const circle = document.createElement('span');
                    circle.className = 'option-circle';
                    
                    const text = document.createElement('span');
                    text.textContent = opt.label;
                    
                    btn.appendChild(circle);
                    btn.appendChild(text);
                    
                    if (opt.isLink) {
                        btn.href = opt.href;
                        btn.target = "_blank";
                        btn.onclick = () => { opt.action(); };
                    } else {
                        btn.onclick = () => {
                            addUserMessage(opt.label);
                            opt.action();
                        };
                    }
                    optContainer.appendChild(btn);
                });
                
                // Append directly to chatBox so the avatar doesn't stretch down
                chatBox.appendChild(optWrapper);
                scrollToBottom();
            }
            else if (step.customWidget === 'number') {
                userInput.placeholder = "Choose Option";
                
                const widgetWrapper = document.createElement('div');
                widgetWrapper.className = 'msg-row bot';
                widgetWrapper.style.paddingLeft = '50px'; // align with bubbles
                
                const widget = document.createElement('div');
                widget.className = 'number-widget';
                
                widget.innerHTML = `
                    <div class="number-widget-header">
                        <span>Min 1</span>
                        <span>Max 20</span>
                    </div>
                    <div class="number-widget-controls">
                        <button class="number-btn" id="numMinus">−</button>
                        <input type="text" class="number-input" id="numValue" value="1" readonly>
                        <button class="number-btn" id="numPlus">+</button>
                    </div>
                    <div class="number-widget-hint">Type in the box or press + or -</div>
                    <button class="number-continue-btn" id="numContinue">CONTINUE</button>
                `;
                
                widgetWrapper.appendChild(widget);
                chatBox.appendChild(widgetWrapper);
                scrollToBottom();
                
                let val = 1;
                const inputEl = widget.querySelector('#numValue');
                widget.querySelector('#numMinus').onclick = () => { if(val > 1) { val--; inputEl.value = val; } };
                widget.querySelector('#numPlus').onclick = () => { if(val < 20) { val++; inputEl.value = val; } };
                widget.querySelector('#numContinue').onclick = () => {
                    addUserMessage(val.toString());
                    leadData[step.field] = val.toString();
                    widgetWrapper.remove(); // hide widget after selection
                    go(step.next);
                };
            }
            else if (step.input) {
                userInput.placeholder = "Type your answer...";
                userInput.type = step.input.type;
                userInput.disabled = false;
                sendBtn.disabled = false;
                userInput.focus();
            } else {
                userInput.placeholder = "Chat ended";
            }
        }

        function resetChat() {
            chatBox.innerHTML = '';
            leadData = {
                path_taken: '', name: '', email: '', phone: '', address: '',
                interest: '', power_usage: '', timeline: '', message: '',
                referral_source: '', conversation_log: []
            };
        }

        async function submitLeadData() {
            if (isSubmitted) return;
            isSubmitted = true;
            try {
                // Failover: Save locally first in case of network drop
                localStorage.setItem('pending_chatbot_lead', JSON.stringify(leadData));
                
                let res = await fetch('submit-chatbot.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(leadData)
                });
                
                if (res.ok) {
                    // Success! Remove from local storage
                    localStorage.removeItem('pending_chatbot_lead');
                    let leadId = null;
                    try {
                        const data = await res.json();
                        if (data && data.lead_id) {
                            leadId = data.lead_id;
                        }
                    } catch (e) {}
                    if (window.parent && window.parent !== window) {
                        window.parent.postMessage({ type: 'chatbotLeadSuccess', lead_id: leadId }, '*');
                    }
                }
            } catch (err) {
                console.error("Submission failed, but lead is saved securely offline.", err);
            }
        }

        // --- Abandonment Recovery System ---
        function autoSubmitAbandonedLead() {
            // Only submit if not already submitted AND we have the core 3 details
            if (isSubmitted) return;
            if (leadData.name && leadData.email && leadData.phone) {
                isSubmitted = true; // Mark as submitted to prevent duplicate
                
                // Add a note that this is an abandoned lead
                let originalMsg = leadData.message || '';
                leadData.message = originalMsg + (originalMsg ? "\n\n" : "") + "[SYSTEM NOTE: Auto-captured. User abandoned the chat before finishing.]";
                
                // Use sendBeacon for guaranteed delivery during page unload
                const blob = new Blob([JSON.stringify(leadData)], { type: 'application/json' });
                navigator.sendBeacon('submit-chatbot.php', blob);
            }
        }

        // Hook into page close/reload events
        window.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                autoSubmitAbandonedLead();
            }
        });
        window.addEventListener('beforeunload', () => {
            autoSubmitAbandonedLead();
        });

        // -----------------------------------

        // Auto-sync offline leads when the chatbot loads
        window.addEventListener('DOMContentLoaded', async () => {
            let pending = localStorage.getItem('pending_chatbot_lead');
            if (pending) {
                try {
                    let res = await fetch('submit-chatbot.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: pending
                    });
                    if (res.ok) {
                        localStorage.removeItem('pending_chatbot_lead');
                        console.log("Offline lead synced successfully!");
                    }
                } catch(e) {}
            }
        });

        function closeWidget() {
            autoSubmitAbandonedLead();
            if (window.parent) {
                window.parent.postMessage('closeChatWidget', '*');
            }
        }

        // Init chat on load
        window.onload = () => {
            // Check if loaded inside an iframe by the widget
            if (window.location.search.includes('widget=1') || window.self !== window.top) {
                document.body.style.backgroundImage = 'none';
                document.body.style.backgroundColor = 'transparent';
                const widget = document.querySelector('.chat-widget');
                widget.style.maxWidth = '100%';
                widget.style.maxHeight = '100%';
                widget.style.borderRadius = '0';
                widget.style.boxShadow = 'none';

                window.addEventListener('message', (event) => {
                    if (event.data === 'startChatWidget' && !window.chatStarted) {
                        window.chatStarted = true;
                        setTimeout(() => go('init'), 100);
                    }
                });
            } else {
                setTimeout(() => go('init'), 300);
            }
        };
    </script>
</body>
</html>
