<?php
// Handle Actions
$message = "";
$error = "";

// Directory for uploads
$uploadDir = '../uploads/reviews/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    // Get image path to delete
    $stmt = $pdo->prepare("SELECT avatar_image FROM reviews WHERE id = ?");
    $stmt->execute([$id]);
    $review = $stmt->fetch();
    
    if ($review && $review['avatar_image']) {
        @unlink('../' . $review['avatar_image']);
    }

    $stmt = $pdo->prepare("DELETE FROM reviews WHERE id = ?");
    if ($stmt->execute([$id])) {
        $message = "Review deleted successfully.";
    } else {
        $error = "Failed to delete review.";
    }
}

// Add / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'] ?? '';
    $review_text = $_POST['review_text'] ?? '';
    $stars = $_POST['stars'] ?? 5;
    $review_date = $_POST['review_date'] ?? date('Y-m-d');
    $status = $_POST['status'] ?? 'Published';
    $avatar_initial = strtoupper(substr($name, 0, 1));
    $avatar_color = $_POST['avatar_color'] ?? 'bg-blue'; // Keep as fallback if needed, or ignore
    
    // Handle Image Upload
    $avatar_image = $_POST['existing_image'] ?? null;
    if (isset($_FILES['avatar_image']) && $_FILES['avatar_image']['error'] === UPLOAD_ERR_OK) {
        $fileLoc = $_FILES['avatar_image']['tmp_name'];
        $fileName = time() . '_' . basename($_FILES['avatar_image']['name']);
        
        // Ensure valid image
        $check = getimagesize($fileLoc);
        if($check !== false) {
             if (move_uploaded_file($fileLoc, $uploadDir . $fileName)) {
                $avatar_image = 'uploads/reviews/' . $fileName;
             } else {
                $error = "Failed to upload image.";
             }
        }
    }

    if (isset($_POST['id']) && !empty($_POST['id'])) {
        // Update
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE reviews SET name=?, review_text=?, stars=?, review_date=?, avatar_initial=?, avatar_color=?, avatar_image=?, status=? WHERE id=?");
        if ($stmt->execute([$name, $review_text, $stars, $review_date, $avatar_initial, $avatar_color, $avatar_image, $status, $id])) {
            $message = "Review updated successfully.";
        } else {
            $error = "Failed to update review.";
        }
    } else {
        // Create
        $stmt = $pdo->prepare("INSERT INTO reviews (name, review_text, stars, review_date, avatar_initial, avatar_color, avatar_image, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt->execute([$name, $review_text, $stars, $review_date, $avatar_initial, $avatar_color, $avatar_image, $status])) {
            $message = "Review added successfully.";
        } else {
            $error = "Failed to add review.";
        }
    }
}

// Fetch Reviews
$stmt = $pdo->query("SELECT * FROM reviews ORDER BY review_date DESC, id DESC");
$reviews = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2">Testimonials / Reviews</h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#reviewModal" onclick="clearForm()">
            <i class="fa-solid fa-plus"></i> Add New Review
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>Avatar / Image</th>
                        <th>Name</th>
                        <th>Review</th>
                        <th>Stars</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reviews as $review): ?>
                        <tr>
                            <td>
                                <?php if (!empty($review['avatar_image'])): ?>
                                    <img src="../<?= htmlspecialchars($review['avatar_image']) ?>" alt="Avatar" class="rounded-circle" style="width: 40px; height: 40px; object-fit: cover;">
                                <?php else: ?>
                                    <div class="rounded-circle d-flex align-items-center justify-content-center text-white <?= htmlspecialchars($review['avatar_color']) ?>" style="width: 40px; height: 40px;">
                                        <?= htmlspecialchars($review['avatar_initial']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($review['name']) ?></td>
                            <td><span class="d-inline-block text-truncate" style="max-width: 200px;"><?= htmlspecialchars($review['review_text']) ?></span></td>
                            <td>
                                <?php for($i=0; $i<$review['stars']; $i++) echo '<i class="fa-solid fa-star text-warning"></i>'; ?>
                            </td>
                            <td><?= date('d M Y', strtotime($review['review_date'])) ?></td>
                            <td>
                                <span class="badge bg-<?= $review['status'] === 'Published' ? 'success' : 'secondary' ?>">
                                    <?= $review['status'] ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-secondary" onclick='editReview(<?= json_encode($review) ?>)'>
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <a href="index.php?page=testimonials&delete=<?= $review['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure?')">
                                    <i class="fa-solid fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="id" id="review_id">
                <input type="hidden" name="existing_image" id="existing_image">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Add New Review</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Customer Name</label>
                        <input type="text" name="name" id="name" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Avatar Image (Overrides Color)</label>
                        <input type="file" name="avatar_image" id="avatar_image" class="form-control" accept="image/*">
                        <div id="current_image_display" class="mt-2"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Fallback Color (If no image)</label>
                        <select name="avatar_color" id="avatar_color" class="form-select">
                            <option value="bg-blue">Blue</option>
                            <option value="bg-red">Red</option>
                            <option value="bg-green">Green</option>
                            <option value="bg-purple">Purple</option>
                            <option value="bg-orange">Orange</option>
                            <option value="bg-dark">Black/Dark</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Review Date</label>
                        <input type="date" name="review_date" id="review_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Rating (Stars)</label>
                        <select name="stars" id="stars" class="form-select">
                            <option value="5">5 Stars</option>
                            <option value="4">4 Stars</option>
                            <option value="3">3 Stars</option>
                            <option value="2">2 Stars</option>
                            <option value="1">1 Star</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Review Text</label>
                        <textarea name="review_text" id="review_text" class="form-control" rows="4" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="Published">Published</option>
                            <option value="Draft">Draft</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save Review</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editReview(data) {
    document.getElementById('review_id').value = data.id;
    document.getElementById('name').value = data.name;
    document.getElementById('avatar_color').value = data.avatar_color;
    document.getElementById('review_date').value = data.review_date;
    document.getElementById('stars').value = data.stars;
    document.getElementById('review_text').value = data.review_text;
    document.getElementById('status').value = data.status;
    
    // Image Handling
    document.getElementById('existing_image').value = data.avatar_image || '';
    const imgDisplay = document.getElementById('current_image_display');
    if (data.avatar_image) {
        imgDisplay.innerHTML = `<img src="../${data.avatar_image}" style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover;"> <span class="text-muted small ms-2">Current Image</span>`;
    } else {
        imgDisplay.innerHTML = '<span class="text-muted small">No image uploaded</span>';
    }

    document.getElementById('modalTitle').innerText = "Edit Review";
    var myModal = new bootstrap.Modal(document.getElementById('reviewModal'));
    myModal.show();
}

function clearForm() {
    document.getElementById('review_id').value = '';
    document.getElementById('existing_image').value = '';
    document.getElementById('name').value = '';
    document.getElementById('review_text').value = '';
    document.getElementById('current_image_display').innerHTML = '';
    document.getElementById('modalTitle').innerText = "Add New Review";
}
</script>

<style>
/* Mimic frontend avatar colors for admin preview */
.bg-blue { background-color: #3b82f6 !important; }
.bg-red { background-color: #ef4444 !important; }
.bg-green { background-color: #22c55e !important; }
.bg-purple { background-color: #a855f7 !important; }
.bg-orange { background-color: #f97316 !important; }
.bg-dark { background-color: #1f2937 !important; }
</style>

