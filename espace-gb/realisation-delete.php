<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/repositories/realisations.php';
admin_require_auth();
$id = (int)filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
$item = null;
$errors = [];
try {
    $post = $_SERVER['REQUEST_METHOD']==='POST';
    if ($post) {
        admin_require_valid_post();
        $pdo = db();
        $pdo->beginTransaction();
    }
    $item = find_realisation($id,$post);
    if (!$item) {
        http_response_code(404);
        throw new DomainException('Fiche introuvable.');
    }
    if ($post) {
        if (input_text($_POST,'revision')!==(string)$item['revision']) {
            throw new DomainException('La fiche a changé. Relisez la version actuelle avant de confirmer.');
        }
        db()->prepare('DELETE FROM realisations WHERE id=?')->execute([$id]);
        db()->commit();
        header('Location: realisations.php?ok=deleted&kind='.$item['kind'],true,303);
        exit;
    }
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $errors[] = $ex instanceof DomainException ? $ex->getMessage() : admin_database_error();
}
admin_shell_start('Suppression'); ?>
<h1>Supprimer la publication</h1>
<?php notices($errors); if ($item): form_open(); ?>
<h2><?= e($item['title']) ?></h2>
<p>La suppression est définitive dans les deux langues. Pour pouvoir republier cette fiche, choisissez plutôt « Archivé » dans le formulaire de modification.</p>
<input type="hidden" name="revision" value="<?= (int)$item['revision'] ?>">
<div class="button-row"><button class="button danger">Confirmer la suppression</button>
<a class="button secondary" href="realisation-edit.php?id=<?= $id ?>">Modifier le statut</a>
<a href="realisations.php">Annuler</a></div></form>
<?php endif; admin_shell_end(); ?>
