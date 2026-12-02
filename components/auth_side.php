<?php
/** The picture side of the log in and sign up pages. Decoration only, so screen readers skip the covers. */
function auth_side(string $heading, string $text): void
{
    ?>
    <section class="auth-art">
        <span class="blob one" aria-hidden="true"></span>
        <span class="blob two" aria-hidden="true"></span>
        <div class="auth-copy">
            <p class="eyebrow"><?= icon('spark') ?><?= e(setting('library_name')) ?></p>
            <h2><?= e($heading) ?></h2>
            <p><?= e($text) ?></p>
        </div>
        <div class="auth-books" aria-hidden="true">
            <span class="cover tone-1"><small>Read</small><b>Inside, for free</b></span>
            <span class="cover tone-3"><small>Borrow</small><b>Take it home</b></span>
            <span class="cover tone-2"><small>Return</small><b>At the desk</b></span>
        </div>
    </section>
    <?php
}
