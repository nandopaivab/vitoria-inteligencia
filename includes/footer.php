<?php
declare(strict_types=1);

$extraScripts = $extraScripts ?? '';
$sistemaNomeFooter = get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa');
?>
        </main>

        <footer class="sgt-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><?= e($sistemaNomeFooter) ?> · Uso administrativo restrito</div>
            <div>Conformidade LGPD (Lei nº 13.709/2018) · <?= date('Y') ?></div>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?= $extraScripts ?>
</body>
</html>
