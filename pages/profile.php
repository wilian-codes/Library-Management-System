<?php
// A person's own profile: who they are, their membership, their name and their password.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/profile.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../components/field.php';

$user = require_login();
$profile = my_profile($user['user_id']);
$canRename = $profile['member_type'] === 'OUTSIDER';
$membershipEnd = $profile['needs_membership'] ? my_membership_end($user['user_id']) : null;
$minLength = setting_int('password_min_length');

$title = 'My profile';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Your account</p>
                <h1>My profile</h1>
                <p class="muted">Your details, your membership and your password.</p>
            </div>
        </section>

        <?php done_message('Your name'); ?>

        <div class="profile-layout">
            <div class="stack">
                <section class="card profile-card">
                    <span class="avatar big" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($profile['first_name'], 0, 1) . mb_substr($profile['last_name'], 0, 1))) ?></span>
                    <h2><?= e("{$profile['first_name']} {$profile['last_name']}") ?></h2>
                    <p class="muted"><?= e(label_of($profile['role'] === 'MEMBER' ? $profile['member_type'] : $profile['role'])) ?></p>
                    <dl>
                        <dt>Email</dt><dd><?= e($profile['email']) ?></dd>
                        <?php if ($profile['employee_no'] !== null): ?>
                            <dt>Employee number</dt><dd><?= e($profile['employee_no']) ?></dd>
                            <dt>Department</dt><dd><?= e($profile['department'] ?? '') ?></dd>
                        <?php endif; ?>
                        <?php if ($profile['phone'] !== null): ?>
                            <dt>Phone</dt><dd><?= e($profile['phone']) ?></dd>
                        <?php endif; ?>
                        <dt>Member since</dt><dd><?= e(format_date($profile['created_at'])) ?></dd>
                    </dl>
                </section>

                <section class="card member-status<?= $profile['needs_membership'] && $membershipEnd === null ? ' none' : '' ?>">
                    <span class="disc big"><?= icon($profile['needs_membership'] && $membershipEnd === null ? 'card' : 'check') ?></span>
                    <div class="grow">
                        <?php if (!$profile['needs_membership']): ?>
                            <h2>Membership not needed</h2>
                            <p class="muted">LRN employees borrow for free.</p>
                        <?php elseif ($membershipEnd !== null): ?>
                            <h2><span class="badge ok">Active</span> until <?= e(format_date($membershipEnd)) ?></h2>
                            <p class="muted">You can borrow and request books.</p>
                            <a class="button light" href="<?= e(url('pages/membership.php')) ?>">See my membership</a>
                        <?php else: ?>
                            <h2><span class="badge bad">Not active</span></h2>
                            <p class="muted">You can read inside for free. A membership lets you borrow.</p>
                            <a class="button" href="<?= e(url('pages/membership.php')) ?>">Get a membership</a>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <div class="stack">
                <section class="card">
                    <h2>Your details</h2>
                    <form method="post" data-api="<?= e(url('api/profile.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="name">
                        <div class="pair">
                            <div>
                                <label for="first_name">First name</label>
                                <input id="first_name" name="first_name" value="<?= e($profile['first_name']) ?>" maxlength="100" autocomplete="given-name" required<?= $canRename ? '' : ' readonly' ?>>
                            </div>
                            <div>
                                <label for="last_name">Last name</label>
                                <input id="last_name" name="last_name" value="<?= e($profile['last_name']) ?>" maxlength="100" autocomplete="family-name" required<?= $canRename ? '' : ' readonly' ?>>
                            </div>
                        </div>
                        <label for="email">Email</label>
                        <input id="email" type="email" value="<?= e($profile['email']) ?>" disabled aria-describedby="email_hint">
                        <p class="hint" id="email_hint">The email can't be changed yet. Ask at the desk if it is wrong.</p>
                        <?php if ($canRename): ?>
                            <button type="submit">Save my name</button>
                        <?php else: ?>
                            <p class="hint">Your name comes from the employee list. Ask HR to change it.</p>
                        <?php endif; ?>
                    </form>
                </section>

                <section class="card">
                    <h2>Change password</h2>
                    <form method="post" data-api="<?= e(url('api/profile.php')) ?>" data-confirm="Change your password? Your other devices will be logged out." data-confirm-yes="Change password">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="password">
                        <input type="text" name="username" value="<?= e($profile['email']) ?>" autocomplete="username" hidden>
                        <label for="current_password">Current password</label>
                        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                        <div class="pair">
                            <div>
                                <label for="new_password">New password</label>
                                <input id="new_password" name="new_password" type="password" minlength="<?= e($minLength) ?>" maxlength="72" autocomplete="new-password" required>
                            </div>
                            <div>
                                <label for="new_password_repeat">New password again</label>
                                <input id="new_password_repeat" name="new_password_repeat" type="password" maxlength="72" autocomplete="new-password" required>
                            </div>
                        </div>
                        <p class="hint">At least <?= e($minLength) ?> characters.</p>
                        <button type="submit">Change password</button>
                    </form>
                </section>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
