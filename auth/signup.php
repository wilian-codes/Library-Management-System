<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/accounts.php';
require __DIR__ . '/../components/field.php';

if (current_user() !== null) {
    redirect('pages/dashboard.php');
}

$isEmployee = ($_GET['type'] ?? 'employee') !== 'outsider';
$type = $isEmployee ? 'EMPLOYEE' : 'OUTSIDER';
$values = $errors = [];
$message = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$values, $errors] = check_signup($type, $_POST);

    if (!csrf_is_valid()) {
        $message = 'This page expired. Please try again.';
    } elseif ($errors) {
        $message = 'Please check the marked fields.';
    } else {
        $message = sign_up($type, $values, $_POST['password']) ?? '';
        $done = $message === '';
    }
}

$title = 'Sign up';
require __DIR__ . '/../components/header.php';
?>
<main class="card narrow">
    <?php if ($done): ?>
        <h1>Check your email</h1>
        <p>We sent a link to <strong><?= e($values['email']) ?></strong>. Open it to finish signing up.</p>
        <p>No email? Check the address, or log in to get a new link.</p>
        <p><a href="<?= e(url('auth/login.php')) ?>">Log in</a></p>
    <?php else: ?>
        <h1>Sign up</h1>
        <nav class="tabs" aria-label="Account type">
            <a href="<?= e(url('auth/signup.php?type=employee')) ?>"<?= $isEmployee ? ' aria-current="page"' : '' ?>>LRN employee</a>
            <a href="<?= e(url('auth/signup.php?type=outsider')) ?>"<?= $isEmployee ? '' : ' aria-current="page"' ?>>Not an employee</a>
        </nav>
        <?php if ($message !== ''): ?>
            <p class="alert" role="alert"><?= e($message) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('auth/signup.php?type=' . strtolower($type))) ?>">
            <?= csrf_field() ?>
            <?php
            if ($isEmployee) {
                field('employee_no', 'Employee number', $values['employee_no'] ?? '', $errors['employee_no'] ?? null, max: 30);
            }
            field('first_name', 'First name', $values['first_name'] ?? '', $errors['first_name'] ?? null, 'text', 'given-name');
            field('last_name', 'Last name', $values['last_name'] ?? '', $errors['last_name'] ?? null, 'text', 'family-name');
            field('email', 'Email', $values['email'] ?? '', $errors['email'] ?? null, 'email', 'username', 254);
            if (!$isEmployee) {
                field('phone', 'Phone number', $values['phone'] ?? '', $errors['phone'] ?? null, 'tel', 'tel', 30);
            }
            field('password', 'Password (at least ' . setting_int('password_min_length') . ' characters)', '', $errors['password'] ?? null, 'password', 'new-password', 72);
            field('password_repeat', 'Password again', '', null, 'password', 'new-password', 72);
            ?>
            <div class="notice"><?= nl2br(e(setting('privacy_notice'))) ?></div>
            <label class="check"><input type="checkbox" name="consent" value="1" required> I agree to the privacy notice</label>
            <?php if (isset($errors['consent'])): ?>
                <p class="error"><?= e($errors['consent']) ?></p>
            <?php endif; ?>
            <button type="submit">Sign up</button>
        </form>
        <p><a href="<?= e(url('auth/login.php')) ?>">I already have an account</a></p>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
