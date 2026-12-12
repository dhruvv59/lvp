<?php
session_start();

header('Content-Type: application/json');

// Security Check
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

// Load Settings
$settingsFile = __DIR__ . '/../data/ai_settings.json';
if (!file_exists($settingsFile)) {
    echo json_encode(['success' => false, 'error' => 'AI Settings not found. Please configure API keys in Admin Settings.']);
    exit;
}

$aiSettings = json_decode(file_get_contents($settingsFile), true);
if (empty($aiSettings['models']) || !is_array($aiSettings['models'])) {
    echo json_encode(['success' => false, 'error' => 'No AI Models configured. Please add a model in Admin Settings.']);
    exit;
}

$text = trim($_POST['text'] ?? '');
$layoutType = trim($_POST['layout_type'] ?? '');
$aiEngine = trim($_POST['ai_engine'] ?? ''); // This is the Model Name
$customInstruction = trim($_POST['custom_instruction'] ?? '');

if (empty($text)) {
    echo json_encode(['success' => false, 'error' => 'No text provided.']);
    exit;
}

// Find selected model configuration
$selectedModelConfig = null;
$modelIndexToUpdate = -1;
foreach ($aiSettings['models'] as $index => $model) {
    if ($model['name'] === $aiEngine) {
        $selectedModelConfig = $model;
        $modelIndexToUpdate = $index;
        break;
    }
}

if (!$selectedModelConfig) {
    echo json_encode(['success' => false, 'error' => "Selected model '$aiEngine' not found in settings."]);
    exit;
}

if (empty($selectedModelConfig['keys'])) {
    echo json_encode(['success' => false, 'error' => "No API keys configured for model '$aiEngine'."]);
    exit;
}

// Round Robin Key Selection for the chosen model
$currentIndex = $selectedModelConfig['current_key_index'] ?? 0;
if ($currentIndex >= count($selectedModelConfig['keys'])) {
    $currentIndex = 0;
}
$apiKey = trim($selectedModelConfig['keys'][$currentIndex]);
$aiSettings['models'][$modelIndexToUpdate]['current_key_index'] = ($currentIndex + 1) % count($selectedModelConfig['keys']);
file_put_contents($settingsFile, json_encode($aiSettings, JSON_PRETTY_PRINT)); // Save updated index

// Auto-Detect Provider
$provider = 'unknown';
$apiUrl = '';
if (strpos($apiKey, 'AIza') === 0) {
    $provider = 'gemini';
} elseif (strpos($apiKey, 'gsk_') === 0) {
    $provider = 'universal';
    $apiUrl = 'https://api.groq.com/openai/v1/chat/completions';
} elseif (strpos($apiKey, 'sk-or-v1-') === 0) {
    $provider = 'universal';
    $apiUrl = 'https://openrouter.ai/api/v1/chat/completions';
} elseif (strpos($apiKey, 'sk-') === 0) {
    $provider = 'universal';
    $apiUrl = 'https://api.openai.com/v1/chat/completions';
}

if ($provider === 'unknown') {
    echo json_encode(['success' => false, 'error' => "Unrecognized API key format. Ensure it starts with AIza, gsk_, or sk-"]);
    exit;
}

// Vision AI: Handle Reference Image
$hasImage = false;
$imageData = null;
$imageMime = null;

if (isset($_FILES['reference_image']) && $_FILES['reference_image']['error'] === UPLOAD_ERR_OK) {
    $tmpName = $_FILES['reference_image']['tmp_name'];
    $imageMime = mime_content_type($tmpName);
    
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];
    if (in_array($imageMime, $allowedMimes)) {
        $imgContent = file_get_contents($tmpName);
        $imageData = base64_encode($imgContent);
        $hasImage = true;
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid image format. Allowed: JPG, PNG, WEBP.']);
        exit;
    }
}

// Helper: Call Gemini API
function callGemini($apiKey, $model, $systemPrompt, $userText, $imgMime = null, $imgData = null) {
    $parts = [['text' => $systemPrompt . "\n\nUser Text/Context:\n" . $userText]];
    if ($imgMime && $imgData) {
        $parts[] = ['inlineData' => ['mimeType' => $imgMime, 'data' => $imgData]];
    }
    $data = [
        'contents' => [['parts' => $parts]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 8192]
    ];
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        $errObj = json_decode($response, true);
        $errMsg = $errObj['error']['message'] ?? $errObj['error'] ?? $response;
        if (is_array($errMsg)) $errMsg = json_encode($errMsg);
        return ['error' => 'Gemini API Error: ' . $errMsg];
    }
    
    $resData = json_decode($response, true);
    if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
        return ['text' => $resData['candidates'][0]['content']['parts'][0]['text']];
    }
    return ['error' => 'Unexpected Gemini response structure.'];
}

// Helper: Call Universal API (OpenAI-compatible)
function callUniversalApi($url, $apiKey, $model, $systemPrompt, $userText) {
    $data = [
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userText]
        ],
        'temperature' => 0.1,
        'max_tokens' => 8192
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'HTTP-Referer: https://yoursite.com', // Required by OpenRouter for free models
        'X-Title: Blog Editor'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        $errObj = json_decode($response, true);
        $errMsg = $errObj['error']['message'] ?? $errObj['error'] ?? $response;
        if (is_array($errMsg)) $errMsg = json_encode($errMsg);
        return ['error' => 'Universal API Error: ' . $errMsg];
    }
    
    $resData = json_decode($response, true);
    if (isset($resData['choices'][0]['message']['content'])) {
        return ['text' => $resData['choices'][0]['message']['content']];
    }
    return ['error' => 'Unexpected response structure.'];
}

// Vision Analysis Logic
$uiDescription = "";
if ($hasImage) {
    // Only Gemini supports vision currently. 
    // If selected model is not Gemini, we must find a Gemini key to do vision analysis.
    if ($provider === 'gemini') {
        // Safe to use current model for vision analysis
        $uiDescription = "CRITICAL INSTRUCTION: A reference image has been provided. You MUST analyze this image visually and output HTML/CSS that closely matches the UI design. Convert the raw user text into the visual structure of the image.";
    } else {
        // Selected model is not Gemini. Find any configured Gemini key.
        $geminiKeyForVision = null;
        $geminiModelForVision = 'gemini-1.5-flash';
        foreach ($aiSettings['models'] as $m) {
            if (!empty($m['keys'])) {
                foreach ($m['keys'] as $k) {
                    if (strpos($k, 'AIza') === 0) {
                        $geminiKeyForVision = $k;
                        $geminiModelForVision = $m['name'];
                        break 2;
                    }
                }
            }
        }
        
        if (!$geminiKeyForVision) {
            echo json_encode(['success' => false, 'error' => 'Image uploaded, but no Gemini model configured. Vision analysis requires at least one Gemini key in settings.']);
            exit;
        }

        // Dual-AI Pipeline Phase 1: Analyze Image with Gemini
        $visionPrompt = "Analyze this UI image in extreme detail. Describe its HTML structure, CSS layout, typography, column alignment, button placement, and overall aesthetic. Another developer will use this description to recreate the UI perfectly. Do not output code, just a highly detailed structural description.";
        $visionResult = callGemini($geminiKeyForVision, $geminiModelForVision, $visionPrompt, "Extract UI components.", $imageMime, $imageData);
        
        if (isset($visionResult['error'])) {
            echo json_encode(['success' => false, 'error' => $visionResult['error']]);
            exit;
        }
        $uiDescription = "UI Reference Description:\n" . $visionResult['text'] . "\n\nCRITICAL: Strictly format the user text following the structure described above.";
    }
}

// Prepare Final Generation Prompt
$systemPrompt = "You are a Senior Frontend UI/UX Developer and HTML/CSS expert formatting content for a premium blog. Your output MUST be ONLY valid HTML code. No conversational text. No markdown wrapping like ```html. Just raw HTML.\n\n";
$systemPrompt .= "CRITICAL RULES:\n";
$systemPrompt .= "1. Preserve ALL the user's core content, facts, and data exactly.\n";
$systemPrompt .= "2. Listen carefully to the user's layout, color, and structure requests.\n";
$systemPrompt .= "3. CRITICAL: Output Production-Ready UI using INLINE CSS STYLES ONLY. Do NOT use Bootstrap, Tailwind, or any external utility classes because they are NOT loaded on the frontend. Use inline styles for layout (flexbox/grid), colors, padding, borders, shadows, typography, and rounded corners to make it look stunning and premium.\n";
$systemPrompt .= "4. Do NOT use shortcodes unless explicitly told to. Write actual HTML UI structures.\n\n";

if ($layoutType === 'custom' || !empty($customInstruction)) {
    $systemPrompt .= "USER'S STRICT UI INSTRUCTION: " . $customInstruction . "\n\n";
} else {
    $systemPrompt .= "USER'S STRICT UI INSTRUCTION: Format this content beautifully into semantic HTML based on what makes sense for the content.\n\n";
}

if (!empty($uiDescription)) {
    $systemPrompt .= $uiDescription;
}

// Final Code Generation
$generatedText = '';
if ($provider === 'gemini') {
    $genResult = callGemini($apiKey, $aiEngine, $systemPrompt, $text, $hasImage ? $imageMime : null, $hasImage ? $imageData : null);
} else {
    $genResult = callUniversalApi($apiUrl, $apiKey, $aiEngine, $systemPrompt, $text);
}

if (isset($genResult['error'])) {
    echo json_encode(['success' => false, 'error' => $genResult['error']]);
    exit;
}

$generatedText = $genResult['text'];

// Clean Markdown Formatting
$generatedText = preg_replace('/^```html\s*/', '', $generatedText);
$generatedText = preg_replace('/```$/', '', $generatedText);
$generatedText = trim($generatedText);

echo json_encode(['success' => true, 'formatted_content' => $generatedText]);
