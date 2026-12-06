<?php
/** Compatibility entry point only; all card changes now use the member workflow. */
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';
require_permission('cards.view');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET'); http_response_code(405);
    exit('Pengelolaan kartu sudah dipindahkan ke menu Anggota & Kartu. Silakan buka data anggota untuk melanjutkan.');
}
if (isset($_GET['edit'])) {
    $stmt = get_db()->prepare('SELECT member_id FROM rfid_cards WHERE id=?');
    $stmt->execute([(int) $_GET['edit']]); $memberId = $stmt->fetchColumn();
    if (!$memberId) { http_response_code(404); exit('Kartu tidak ditemukan.'); }
    redirect('members.php?view='.(int) $memberId.'#member-cards');
}
$query = get_param('q');
redirect('members.php'.($query!=='' ? '?'.http_build_query(['q'=>$query]) : ''));
