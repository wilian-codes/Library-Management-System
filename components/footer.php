<?php // Page end. Set $scripts = ['forms.js', ...] before requiring this file if the page needs them. ?>
<?php foreach ($scripts ?? [] as $script): ?>
    <script src="<?= e(asset("scripts/$script")) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
