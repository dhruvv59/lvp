(function () {
  // Prevent execution on testing pages to avoid conflicts with 3rd party bots
  if (window.location.href.indexOf("chatbot-test") !== -1) return;

  // Prevent duplicate execution
  if (document.getElementById("lvp-chat-widget-btn")) return;

  // LVP Renewables Chat Widget Launcher
  var scriptTag = document.currentScript || document.querySelector('script[src*="chat-widget.js"]');
  var scriptSrc = scriptTag ? scriptTag.src : "";
  
  // Extract base URL robustly
  var baseUrl = "";
  if (scriptSrc) {
    baseUrl = scriptSrc.substring(0, scriptSrc.lastIndexOf("/"));
  } else {
    // Fallback if script tag is totally hidden (dynamic injection)
    baseUrl = window.location.pathname.includes('/mb/') ? '/mb' : '';
  }

  // Create the CSS for the widget
  var style = document.createElement("style");
  style.innerHTML = `
        @keyframes chatPulse {
            0% { box-shadow: 0 0 0 0 rgba(236, 94, 42, 0.7); }
            70% { box-shadow: 0 0 0 20px rgba(236, 94, 42, 0); }
            100% { box-shadow: 0 0 0 0 rgba(236, 94, 42, 0); }
        }
        @keyframes chatWiggle {
            0%, 100% { transform: rotate(0deg) scale(1.1); }
            25% { transform: rotate(-12deg) scale(1.1); }
            50% { transform: rotate(12deg) scale(1.1); }
            75% { transform: rotate(-12deg) scale(1.1); }
        }
        #lvp-chat-widget-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            height: 60px;
            width: 60px; /* Start as circle */
            background-color: #40bdf5; /* Pill background matching chat header */
            border-radius: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            cursor: pointer;
            z-index: 999999;
            display: flex;
            align-items: center;
            padding: 0;
            transition: width 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55), transform 0.3s, opacity 0.5s;
            animation: chatPulse 2s infinite;
            
            /* Hidden initially */
            opacity: 0;
            transform: translateY(20px);
            pointer-events: none;
        }
        #lvp-chat-widget-btn.show-btn {
            opacity: 1;
            transform: translateY(0);
            pointer-events: auto;
        }
        #lvp-chat-widget-btn.slide-out {
            width: 250px; /* Expand width */
            animation: none; /* stop pulsing when expanded */
        }
        #lvp-chat-widget-btn:hover {
            transform: scale(1.03);
        }
        .chat-btn-text {
            color: white;
            font-family: 'proxima-nova', sans-serif;
            font-weight: 600;
            font-size: 15px;
            white-space: nowrap;
            opacity: 0;
            margin-left: 0; /* Changed from 20px to 0 to prevent pushing icon */
            transition: opacity 0.3s, margin-left 0.3s;
            transition-delay: 0.2s;
            max-width: 0;
            display: inline-block;
            overflow: hidden; /* Prevent text spilling */
        }
        #lvp-chat-widget-btn.slide-out .chat-btn-text {
            opacity: 1;
            max-width: 200px; /* Instead of width: auto, use max-width for smooth transition */
            margin-left: 20px; /* Add margin only when expanded */
        }
        #lvp-chat-widget-btn.chat-is-open .chat-btn-text,
        #lvp-chat-widget-btn.chat-is-open .chat-btn-badge {
            display: none; /* Hide text and badge when open */
        }
        .chat-btn-icon-wrapper {
            width: 50px;
            height: 50px;
            background-color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            position: absolute;
            right: 5px; /* Lock to right edge */
            top: 5px; /* Lock to top edge */
        }
        .chat-btn-icon-wrapper svg {
            width: 24px;
            height: 24px;
            fill: #f59e0b;
        }
        .chat-btn-icon-wrapper svg.close-icon {
            display: none;
            fill: #555;
            width: 20px;
            height: 20px;
        }
        #lvp-chat-widget-btn.chat-is-open .chat-btn-icon-wrapper svg.chat-icon {
            display: none;
        }
        #lvp-chat-widget-btn.chat-is-open .chat-btn-icon-wrapper svg.close-icon {
            display: block;
        }
        #lvp-chat-widget-btn.chat-is-open {
            display: none !important; /* completely hide button when chat is open (since there's a close button in the header) */
        }
        .chat-btn-badge {
            position: absolute;
            top: -6px; /* Stick out above the blue pill */
            right: -6px; /* Stick out to the right */
            background-color: #ef4444; /* red */
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 12px;
            font-family: Arial, sans-serif;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        #lvp-chat-widget-container {
            position: fixed !important;
            bottom: 20px !important;
            right: 20px !important;
            width: 350px !important;
            height: 500px !important;
            max-height: calc(100vh - 120px) !important;
            max-width: calc(100vw - 40px) !important;
            background: transparent;
            z-index: 999999;
            display: none;
            opacity: 0;
            transform: translateY(20px);
            transition: opacity 0.3s, transform 0.3s;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        #lvp-chat-widget-container.open {
            display: block;
            opacity: 1;
            transform: translateY(0);
        }
        #lvp-chat-iframe {
            width: 100%;
            height: 100%;
            border: none;
            background: white;
            border-radius: 12px;
        }
        @media (max-width: 768px) {
            #lvp-chat-widget-container {
                bottom: 15px !important; /* Move down on mobile to utilize bottom space */
                right: 15px !important;
            }
            #lvp-chat-widget-btn {
                bottom: 15px !important;
                right: 15px !important;
                z-index: 1000000; /* Ensure button stays on top */
            }
            #lvp-chat-widget-btn.chat-is-open {
                display: none !important;
            }
        }
    `;
  document.head.appendChild(style);

  // Create the button
  var btn = document.createElement("div");
  btn.id = "lvp-chat-widget-btn";
  btn.innerHTML = `
    <span class="chat-btn-text">Get Free Solar Quote</span>
    <div class="chat-btn-icon-wrapper">
        <div class="chat-btn-badge">1</div>
        <svg class="chat-icon" viewBox="0 0 24 24"><path d="M22 6h-3v9H6v3c0 1.1.9 2 2 2h10l4 4V8c0-1.1-.9-2-2-2zm-5 7V4c0-1.1-.9-2-2-2H3c-1.1 0-2 .9-2 2v14l4-4h10c1.1 0 2-.9 2-2z"/></svg>
        <svg class="close-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12 19 6.41z"/></svg>
    </div>
  `;
  document.body.appendChild(btn);

  // Get URLs for tracking
  var enquiryUrl = encodeURIComponent(window.location.href);
  var referrerUrl = encodeURIComponent(document.referrer || "");
  var cacheBuster = "14"; // Fixed version for fast CDN caching

  // Iframe src (chatbot.php)
  var iframeUrl = baseUrl
    ? baseUrl + "/chatbot.php?widget=1&v=" + cacheBuster + "&e_url=" + enquiryUrl + "&r_url=" + referrerUrl
    : "/chatbot.php?widget=1&v=" + cacheBuster + "&e_url=" + enquiryUrl + "&r_url=" + referrerUrl;

  // Create the iframe container
  var container = document.createElement("div");
  container.id = "lvp-chat-widget-container";
  container.innerHTML = `<iframe id="lvp-chat-iframe" src="${iframeUrl}"></iframe>`;
  document.body.appendChild(container);

  var iframeLoaded = false;

  // Toggle logic
  var isOpen = false;
  btn.addEventListener("click", function () {
    isOpen = !isOpen;
    if (isOpen) {
      container.style.display = "block";
      
      // Tell the iframe to start the chat animation now that it's visible
      var iframeEl = document.getElementById('lvp-chat-iframe');
      if (iframeEl && iframeEl.contentWindow) {
          iframeEl.contentWindow.postMessage("startChatWidget", "*");
      }

      btn.classList.add("chat-is-open");
      
      // Prevent background scrolling on mobile devices (iOS fix)
      if (window.innerWidth <= 768) {
        document.body.style.overflow = "hidden";
      }

      // slight delay for transition
      setTimeout(function () {
        container.classList.add("open");
      }, 10);
    } else {
      container.classList.remove("open");

      btn.classList.remove("chat-is-open");

      // Re-enable background scrolling
      if (window.innerWidth <= 768) {
        document.body.style.overflow = "";
      }

      setTimeout(function () {
        container.style.display = "none";
      }, 300);
    }
  });

  // Listen for messages from iframe to close it programmatically
  window.addEventListener("message", function (event) {
    if (event.data === "closeChatWidget") {
      if (isOpen) btn.click();
    }
  });

  // Initial Appearance (Delay: 2.5 seconds after page load)
  setTimeout(function() {
    if (!isOpen) {
        btn.classList.add('show-btn');
    }
  }, 2500);

  // Auto-open animation logic (Delay: 6 seconds after page load)
  setTimeout(function() {
    if (!isOpen) {
        btn.classList.add('slide-out');
    }
  }, 6000);

  // Auto-open the bot (Delay: 12 seconds after page load)
  setTimeout(function() {
    if (!isOpen) {
      btn.click();
    }
  }, 12000);
})();
