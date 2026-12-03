<?php
declare(strict_types=1);
$page_title = 'Edit Personal Info';
require_once __DIR__ . '/includes/header.php';

$pdo = db();
$user_id = (int)$user['user_id'];
$avatar_dir = APP_ROOT . '/uploads/profile-images/';   // same folder the page links to (url('uploads/...'))

// Handle profile update
if (is_post()) {
    require_csrf();

    $name  = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $bio   = mb_substr(trim((string)($_POST['bio'] ?? '')), 0, 500);
    $errors = [];

    if ($name === '' || $email === '') {
        $errors[] = 'Name and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        // users.email is UNIQUE: tell the user instead of crashing
        $dup = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND user_id <> ?');
        $dup->execute([$email, $user_id]);
        if ($dup->fetchColumn()) {
            $errors[] = 'That email address is already used by another account.';
        }
    }

    // Optional profile photo (jpg, png or webp, max 2 MB, must really be an image)
    $old_avatar = (string)($user['avatar'] ?? '');
    $avatar_name = $old_avatar;
    $file = $_FILES['avatar'] ?? null;
    if (!$errors && $file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The photo could not be uploaded. Please try again.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'The photo must be smaller than 2 MB.';
        } elseif (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($file['tmp_name']) === false) {
            $errors[] = 'Invalid image format. Use JPG, PNG or WEBP.';
        } else {
            if (!is_dir($avatar_dir)) {
                mkdir($avatar_dir, 0755, true);
            }
            $new_name = 'avatar_' . $user_id . '_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $avatar_dir . $new_name)) {
                $avatar_name = $new_name;
            } else {
                $errors[] = 'The photo could not be saved on the server.';
            }
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, bio = ?, avatar = ? WHERE user_id = ?');
        $stmt->execute([$name, $email, $phone, $bio, $avatar_name, $user_id]);

        // Remove the previous photo file once the new one is saved
        if ($old_avatar !== '' && $old_avatar !== $avatar_name && is_file($avatar_dir . $old_avatar)) {
            unlink($avatar_dir . $old_avatar);
        }

        $_SESSION['user']['name'] = $name;
        $_SESSION['user']['email'] = $email;

        flash_set('success', 'Profile updated successfully.');
        redirect('profile/edit.php');
    }

    flash_set('error', implode(' ', $errors));
    redirect('profile/edit.php');
}
?>

<div class="card" style="max-width: 900px; margin: 0 auto;">
    <div class="card-header">
        <h3 style="font-weight: 700; font-size: 1.125rem;">Personal Information</h3>
        <p style="font-size: 0.875rem; color: var(--text-muted);">Manage your account details and profile identity.</p>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            
            <div style="display: flex; gap: 3rem; flex-wrap: wrap;">
                <!-- Avatar Section -->
                <div style="flex: 1; min-width: 200px; text-align: center;">
                    <div style="position: relative; display: inline-block;">
                        <?php if (!empty($user['avatar'])): ?>
                            <img src="<?= e(url('uploads/profile-images/' . $user['avatar'])) ?>" alt="" class="avatar-lg">
                        <?php else: ?>
                            <div class="avatar-lg" style="background: var(--primary-soft); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 3rem; font-weight: 800;">
                                <?= strtoupper(substr($user['name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <label for="avatar-input" style="position: absolute; bottom: 5px; right: 5px; background: var(--primary); color: #fff; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; border: 3px solid #fff;">
                            <i class="fas fa-camera"></i>
                        </label>
                        <input type="file" name="avatar" id="avatar-input" accept="image/png,image/jpeg,image/webp" style="display: none;" onchange="this.form.submit()">
                    </div>
                    <h4 style="margin-top: 1rem; font-weight: 700;"><?= e($user['name']) ?></h4>
                    <p style="font-size: 0.875rem; color: var(--text-muted);"><?= e($user['email']) ?></p>
                </div>

                <!-- Form Section -->
                <div style="flex: 2; min-width: 300px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
                        <div class="form-group">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control" value="<?= e($user['name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>" placeholder="+91 98765 43210">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" value="<?= e($user['email']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Bio / Delivery Notes</label>
                        <textarea name="bio" class="form-control" rows="4" placeholder="Tell us about yourself or add general delivery notes..."><?= e($user['bio'] ?? '') ?></textarea>
                    </div>

                    <div style="margin-top: 2rem; display: flex; gap: 1rem;">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="<?= e(url('profile/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
