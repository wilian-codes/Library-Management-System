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
require __DIR__ . '/../components/auth_side.php';
?>
<main class="auth">
    <?php auth_side('Borrow books, skip the paperwork.', $isEmployee ? 'LRN employees borrow for free. Use the employee number on your company ID.' : 'Read inside for free. A membership lets you borrow and take books home.'); ?>
    <section class="auth-form">
    <?php if ($done): ?>
        <span class="disc big"><?= icon('check') ?></span>
        <h1>Check your email</h1>
        <p>We sent a link to <strong><?= e($values['email']) ?></strong>. Open it to finish signing up.</p>
        <p class="muted">No email? Check the address, or log in to get a new link.</p>
        <p><a class="button" href="<?= e(url('auth/login.php')) ?>">Log in</a></p>
    <?php else: ?>
        <h1>Sign up</h1>
        <p class="muted">Already have an account? <a href="<?= e(url('auth/login.php')) ?>">Log in</a></p>
        <nav class="tabs" aria-label="Account type">
            <a href="<?= e(url('auth/signup.php?type=employee')) ?>"<?= $isEmployee ? ' aria-current="page"' : '' ?>><?= icon('card') ?>LRN employee</a>
            <a href="<?= e(url('auth/signup.php?type=outsider')) ?>"<?= $isEmployee ? '' : ' aria-current="page"' ?>><?= icon('user') ?>Not an employee</a>
        </nav>
        <?php if ($message !== ''): ?>
            <p class="alert" role="alert"><?= icon('alert') ?><span><?= e($message) ?></span></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('auth/signup.php?type=' . strtolower($type))) ?>">
            <?= csrf_field() ?>
            <?php
            if ($isEmployee) {
                field('employee_no', 'Employee number', $values['employee_no'] ?? '', $errors['employee_no'] ?? null, max: 30);
            }
            ?>
            <div class="pair">
                <div><?php field('first_name', 'First name', $values['first_name'] ?? '', $errors['first_name'] ?? null, 'text', 'given-name'); ?></div>
                <div><?php field('last_name', 'Last name', $values['last_name'] ?? '', $errors['last_name'] ?? null, 'text', 'family-name'); ?></div>
            </div>
            <?php
            field('email', 'Email', $values['email'] ?? '', $errors['email'] ?? null, 'email', 'username', 254);
            if (!$isEmployee) {
                field('phone', 'Phone number', $values['phone'] ?? '', $errors['phone'] ?? null, 'tel', 'tel', 30);
            }
            ?>
            <div class="pair">
                <div><?php field('password', 'Password (at least ' . setting_int('password_min_length') . ' characters)', '', $errors['password'] ?? null, 'password', 'new-password', 72); ?></div>
                <div><?php field('password_repeat', 'Password again', '', null, 'password', 'new-password', 72); ?></div>
            </div>
            <details class="notice-box">
                <summary>Privacy notice</summary>
                <div class="notice"><?= nl2br(e(setting('privacy_notice'))) ?></div>
            </details>
            <label class="check"><input type="checkbox" name="consent" value="1" required> I agree to the privacy notice</label>
            <?php if (isset($errors['consent'])): ?>
                <p class="error"><?= e($errors['consent']) ?></p>
            <?php endif; ?>
            <button class="wide" type="submit">Sign up</button>
        </form>
    <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../components/footer.php'; ?>
