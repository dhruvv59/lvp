<?php
if (!defined('BASE_URL')) {
    exit('No direct script access allowed');
}

require_permission('settings.manage');

$settingsFile = __DIR__ . '/../data/ai_settings.json';

// Default configuration with one model just in case
$aiSettings = [
    'models' => [
        [
            'name' => 'gemini-1.5-flash',
            'keys' => [],
            'current_key_index' => 0
        ]
    ]
];

if (file_exists($settingsFile)) {
    $fileData = json_decode(file_get_contents($settingsFile), true);
    if (is_array($fileData) && isset($fileData['models'])) {
        $aiSettings['models'] = $fileData['models'];
    }
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    
    $newModels = [];
    if (!empty($_POST['models']) && is_array($_POST['models'])) {
        foreach ($_POST['models'] as $m) {
            $name = trim($m['name'] ?? '');
            if (empty($name)) continue; // Skip empty model names
            
            $keys = [];
            if (!empty($m['keys']) && is_array($m['keys'])) {
                foreach ($m['keys'] as $k) {
                    $cleanedKey = trim($k);
                    if (!empty($cleanedKey)) {
                        $keys[] = $cleanedKey;
                    }
                }
            }
            
            if (!empty($keys)) {
                $newModels[] = [
                    'name' => $name,
                    'keys' => array_unique($keys),
                    'current_key_index' => 0 // Reset index on save
                ];
            }
        }
    }
    
    // Always ensure at least an empty structure if they delete everything
    if (empty($newModels)) {
        $newModels = [
            [
                'name' => 'gemini-1.5-flash',
                'keys' => [],
                'current_key_index' => 0
            ]
        ];
    }
    
    $aiSettings['models'] = $newModels;
    
    // Save
    if (!is_dir(dirname($settingsFile))) {
        mkdir(dirname($settingsFile), 0755, true);
    }
    file_put_contents($settingsFile, json_encode($aiSettings, JSON_PRETTY_PRINT));
    
    $msg = "AI Settings updated successfully. Providers will be auto-detected based on API keys.";
}
?>

<div class="be-header">
    <h2 class="be-title">
        <i class="fa-solid fa-robot me-2"></i> AI Models Configuration
    </h2>
</div>

<?php if (isset($msg)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-check-circle me-2"></i> <?= htmlspecialchars($msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- <div class="alert alert-info border-0 shadow-sm mb-4">
    <h5 class="fw-bold"><i class="fa-solid fa-wand-magic-sparkles me-2"></i> Zero-Config Architecture Active</h5>
    <p class="mb-0">You no longer need to select providers (Gemini, Groq, OpenAI) or enter complex Endpoint URLs. Simply add a Model Name and its API Keys. Our system will <strong>automatically detect the provider</strong> based on your API Key and route requests seamlessly.</p>
</div> -->

<!-- API Key Tester Button -->
<div class="mb-4 text-end">
    <button type="button" class="btn btn-outline-primary fw-bold px-4" data-bs-toggle="modal" data-bs-target="#apiKeyTesterModal">
        <i class="fa-solid fa-vial-circle-check me-2"></i> Test API Key
    </button>
</div>

<form method="POST" action="index.php?page=ai-settings" id="aiSettingsForm">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
    
    <div id="modelsContainer">
        <?php foreach ($aiSettings['models'] as $index => $modelConfig): ?>
            <div class="card shadow-sm border-0 mb-4 model-card" data-index="<?= $index ?>">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-microchip me-2"></i> AI Model</h5>
                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-model" onclick="removeModel(this)">
                        <i class="fa-solid fa-trash me-1"></i> Remove Model
                    </button>
                </div>
                <div class="card-body p-4">
                    
                    <div class="mb-4">
                        <label class="form-label fw-bold">Model Name</label>
                        <input type="text" name="models[<?= $index ?>][name]" class="form-control" value="<?= htmlspecialchars($modelConfig['name']) ?>" placeholder="e.g., gemini-1.5-flash or llama3-70b-8192" required>
                        <small class="text-muted">This exact name will appear in the Blog Editor dropdown.</small>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold">API Keys (Load Balancing)</label>
                        <div class="keys-container">
                            <?php if (empty($modelConfig['keys'])): ?>
                                <div class="input-group mb-2 key-row">
                                    <span class="input-group-text"><i class="fa-solid fa-key"></i></span>
                                    <input type="text" name="models[<?= $index ?>][keys][]" class="form-control" placeholder="Enter API Key (e.g. AIza... or gsk_... or sk-...)">
                                    <button type="button" class="btn btn-outline-danger" onclick="removeKey(this)"><i class="fa-solid fa-times"></i></button>
                                </div>
                            <?php else: ?>
                                <?php foreach ($modelConfig['keys'] as $key): ?>
                                    <div class="input-group mb-2 key-row">
                                        <span class="input-group-text"><i class="fa-solid fa-key"></i></span>
                                        <input type="text" name="models[<?= $index ?>][keys][]" class="form-control" value="<?= htmlspecialchars($key) ?>" placeholder="Enter API Key">
                                        <button type="button" class="btn btn-outline-danger" onclick="removeKey(this)"><i class="fa-solid fa-times"></i></button>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="addKey(this, <?= $index ?>)">
                            <i class="fa-solid fa-plus me-1"></i> Add Key to this Model
                        </button>
                    </div>

                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-5">
        <button type="button" class="btn btn-outline-dark fw-bold" onclick="addNewModel()">
            <i class="fa-solid fa-plus me-2"></i> Add Another Model
        </button>
        <button type="submit" class="btn btn-success fw-bold px-4 py-2 shadow">
            <i class="fa-solid fa-save me-2"></i> Save All AI Settings
        </button>
    </div>
</form>

<script>
let modelCounter = <?= count($aiSettings['models']) ?>;

function removeKey(btn) {
    const container = btn.closest('.keys-container');
    if (container.querySelectorAll('.key-row').length > 1) {
        btn.closest('.key-row').remove();
    } else {
        btn.closest('.key-row').querySelector('input').value = '';
    }
}

function addKey(btn, modelIndex) {
    const container = btn.previousElementSibling;
    const div = document.createElement('div');
    div.className = 'input-group mb-2 key-row';
    div.innerHTML = `
        <span class="input-group-text"><i class="fa-solid fa-key"></i></span>
        <input type="text" name="models[${modelIndex}][keys][]" class="form-control" placeholder="Enter API Key">
        <button type="button" class="btn btn-outline-danger" onclick="removeKey(this)"><i class="fa-solid fa-times"></i></button>
    `;
    container.appendChild(div);
}

function removeModel(btn) {
    const cards = document.querySelectorAll('.model-card');
    if (cards.length > 1) {
        if(confirm('Are you sure you want to remove this model and all its keys?')) {
            btn.closest('.model-card').remove();
        }
    } else {
        alert("You must have at least one AI model configured.");
    }
}

function addNewModel() {
    const container = document.getElementById('modelsContainer');
    const index = modelCounter++;
    
    const div = document.createElement('div');
    div.className = 'card shadow-sm border-0 mb-4 model-card';
    div.setAttribute('data-index', index);
    div.innerHTML = `
        <div class="card-header bg-white border-bottom-0 pt-4 pb-0 d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-microchip me-2"></i> AI Model</h5>
            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-model" onclick="removeModel(this)">
                <i class="fa-solid fa-trash me-1"></i> Remove Model
            </button>
        </div>
        <div class="card-body p-4">
            <div class="mb-4">
                <label class="form-label fw-bold">Model Name</label>
                <input type="text" name="models[${index}][name]" class="form-control" placeholder="e.g., gemini-1.5-flash or llama3-70b-8192" required>
                <small class="text-muted">This exact name will appear in the Blog Editor dropdown.</small>
            </div>
            <div class="mb-2">
                <label class="form-label fw-bold">API Keys (Load Balancing)</label>
                <div class="keys-container">
                    <div class="input-group mb-2 key-row">
                        <span class="input-group-text"><i class="fa-solid fa-key"></i></span>
                        <input type="text" name="models[${index}][keys][]" class="form-control" placeholder="Enter API Key">
                        <button type="button" class="btn btn-outline-danger" onclick="removeKey(this)"><i class="fa-solid fa-times"></i></button>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="addKey(this, ${index})">
                    <i class="fa-solid fa-plus me-1"></i> Add Key to this Model
                </button>
            </div>
        </div>
    `;
    container.appendChild(div);
}
</script>

<!-- API Key Tester Modal -->
<div class="modal fade" id="apiKeyTesterModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-light border-0">
        <h5 class="modal-title fw-bold"><i class="fa-solid fa-vial-circle-check text-primary me-2"></i> API Key Diagnostics</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <div class="mb-3">
            <label class="form-label fw-bold">Enter your API Key to test</label>
            <input type="text" id="testApiKeyInput" class="form-control" placeholder="sk-..., AIza..., gsk_...">
        </div>
        <button type="button" id="btnTestApiKey" class="btn btn-primary w-100 fw-bold mb-4" onclick="testApiKey()">
            <i class="fa-solid fa-bolt me-1"></i> Run Diagnostics
        </button>
        
        <div id="testApiOutputBox" class="d-none">
            <label class="form-label fw-bold text-muted small">DIAGNOSTIC OUTPUT:</label>
            <pre id="testApiOutputText" class="bg-dark text-light p-3 rounded-3" style="font-size: 13px; white-space: pre-wrap;"></pre>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
async function testApiKey() {
    const input = document.getElementById('testApiKeyInput').value.trim();
    const btn = document.getElementById('btnTestApiKey');
    const outBox = document.getElementById('testApiOutputBox');
    const outText = document.getElementById('testApiOutputText');
    
    if(!input) {
        alert("Please enter an API key to test.");
        return;
    }
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin me-1"></i> Testing...';
    outBox.classList.remove('d-none');
    outText.textContent = "Connecting to API Provider...";
    outText.style.color = '#e2e8f0'; // Light gray
    
    try {
        const formData = new URLSearchParams();
        formData.append('api_key', input);
        
        const response = await fetch('api/test-ai-key.php', {
            method: 'POST',
            body: formData,
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            }
        });
        
        const data = await response.json();
        if(data.success) {
            outText.textContent = data.message;
            outText.style.color = '#4ade80'; // Bright green
        } else {
            outText.textContent = data.error;
            outText.style.color = '#f87171'; // Bright red
        }
    } catch(e) {
        outText.textContent = "❌ Network Error: " + e.message;
        outText.style.color = '#f87171'; // Bright red
    }
    
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-bolt me-1"></i> Run Diagnostics';
}
</script>
