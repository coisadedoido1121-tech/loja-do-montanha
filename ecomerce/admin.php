<?php
session_start();
require_once __DIR__ . '/db.php';

// ==========================================
// Área Administrativa — ZE Shop
// - Requer login como administrador (users.is_admin = 1)
// - Proteção CSRF
// - CRUD de produtos (listar, criar, editar, excluir)
// - Migração automática: adiciona coluna is_admin e cria/eleva um admin padrão
// ==========================================

// CSRF helpers
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function csrf_token() { return $_SESSION['csrf']; }
function verify_csrf($token) { return isset($_SESSION['csrf']) && is_string($token) && hash_equals($_SESSION['csrf'], $token); }

function current_user() { return $_SESSION['user'] ?? null; }

function ensure_admin_setup() {
    if (!db_ready()) { return; }
    // 1) Adicionar coluna is_admin se não existir
    $col = db_fetch_one('SHOW COLUMNS FROM users LIKE "is_admin"');
    if (!$col) {
        db_exec('ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0');
    }
    // 2) Garantir pelo menos um administrador
    $hasAdmin = db_fetch_one('SELECT id FROM users WHERE is_admin = 1 LIMIT 1');
    if (!$hasAdmin) {
        $email = 'admin@local.test';
        $u = db_fetch_one('SELECT id FROM users WHERE email = ?', [$email]);
        if ($u) {
            db_exec('UPDATE users SET is_admin = 1 WHERE id = ?', [$u['id']]);
        } else {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            db_exec('INSERT INTO users (name, email, password_hash, is_admin) VALUES (?,?,?,1)', ['Admin', $email, $hash]);
        }
    }
}

function user_is_admin(): bool {
    $u = current_user();
    if (!$u) { return false; }
    if (!db_ready()) { return false; }
    $row = db_fetch_one('SELECT is_admin FROM users WHERE id = ?', [$u['id']]);
    return $row && (int)$row['is_admin'] === 1;
}

ensure_admin_setup();

// Gate: exige login e permissão de admin
if (!current_user()) {
    header('Location: index.php?page=login&next=' . urlencode('admin.php'));
    exit;
}
if (!user_is_admin()) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><link rel="stylesheet" href="assets/style.css"><title>Acesso negado</title></head><body><div class="container" style="margin-top:20px;"><div class="banner" style="color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Acesso negado. Esta área é restrita a administradores.</div><div class="section"></div><a class="btn" href="index.php">Voltar à loja</a></div></body></html>';
    exit;
}

// Ações (POST + CSRF)
$action = $_POST['action'] ?? null;
if ($action) {
    $token = $_POST['csrf'] ?? '';
    if (!verify_csrf($token)) {
        http_response_code(400);
        echo 'Falha de validação do formulário (CSRF inválido).';
        exit;
    }
    if ($action === 'create_product') {
        $name = trim($_POST['name'] ?? '');
        $price = (string)($_POST['price'] ?? '');
        $image = trim($_POST['image'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $priceNum = is_numeric(str_replace([','], ['.'], $price)) ? (float)str_replace([','], ['.'], $price) : -1;
        if ($name === '' || $category === '' || $image === '' || $description === '' || $priceNum < 0) {
            header('Location: admin.php?section=product_new&err=1'); exit;
        }
        if (!db_ready()) { header('Location: admin.php?section=product_new&err=db'); exit; }
        db_exec('INSERT INTO products (name, price, image, description, category) VALUES (?,?,?,?,?)', [$name, $priceNum, $image, $description, $category]);
        header('Location: admin.php?ok=created'); exit;
    }
    if ($action === 'update_product') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $price = (string)($_POST['price'] ?? '');
        $image = trim($_POST['image'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $priceNum = is_numeric(str_replace([','], ['.'], $price)) ? (float)str_replace([','], ['.'], $price) : -1;
        if ($id <= 0 || $name === '' || $category === '' || $image === '' || $description === '' || $priceNum < 0) {
            header('Location: admin.php?section=product_edit&id=' . $id . '&err=1'); exit;
        }
        if (!db_ready()) { header('Location: admin.php?section=product_edit&id=' . $id . '&err=db'); exit; }
        db_exec('UPDATE products SET name = ?, price = ?, image = ?, description = ?, category = ? WHERE id = ?', [$name, $priceNum, $image, $description, $category, $id]);
        header('Location: admin.php?ok=updated'); exit;
    }
    if ($action === 'delete_product') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { header('Location: admin.php?err=1'); exit; }
        if (!db_ready()) { header('Location: admin.php?err=db'); exit; }
        db_exec('DELETE FROM products WHERE id = ?', [$id]);
        header('Location: admin.php?ok=deleted'); exit;
    }
}

// Views
$section = $_GET['section'] ?? 'products';

function money_br($value) { return 'R$ ' . number_format((float)$value, 2, ',', '.'); }

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin — ZE Shop</title>
    <link rel="stylesheet" href="assets/style.css" />
    <style>
        .admin-header { display:flex; gap:10px; align-items:center; justify-content:space-between; margin: 12px 0 16px; }
        .admin-nav { display:flex; gap:8px; flex-wrap:wrap; }
        .table { width:100%; border-collapse: collapse; }
        .table th, .table td { border-bottom:1px solid rgba(0,0,0,.1); padding:8px; text-align:left; }
        .right { text-align:right; }
        .cell-actions { display:flex; gap:6px; justify-content:flex-end; }
        .muted { color: #666; font-size: 14px; }
        .grid-2 { display:grid; grid-template-columns: 1fr; gap:10px; }
        @media (min-width: 800px) { .grid-2 { grid-template-columns: 1fr 1fr; } }
        textarea.input-like { width: 100%; min-height: 100px; padding: 8px; border-radius: 8px; border: 1px solid rgba(0,0,0,.15); font-size: 14px; }
    </style>
</head>
<body>
<header>
    <div class="container nav">
        <div class="brand"><a href="admin.php">ZE <span>Admin</span></a></div>
        <nav class="menu admin-nav">
            <a class="pill" href="admin.php?section=products">Produtos</a>
            <a class="pill" href="admin.php?section=product_new">Novo produto</a>
            <a class="pill" href="index.php">Ir para loja</a>
        </nav>
        <div class="menu">
            <form method="post" action="index.php" style="margin:0;">
                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                <input type="hidden" name="action" value="logout" />
                <button class="btn secondary" type="submit">Sair</button>
            </form>
        </div>
    </div>
</header>

<main>
    <section class="hero">
        <div class="container">
            <?php if (!db_ready()): ?>
                <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Banco indisponível. A administração requer conexão ao banco. <?php echo htmlspecialchars((string)db_error()); ?></div>
            <?php endif; ?>

            <?php if (isset($_GET['ok'])): ?>
                <?php $ok = $_GET['ok']; $msg = $ok==='created'?'Produto criado.':($ok==='updated'?'Produto atualizado.':($ok==='deleted'?'Produto excluído.':'')); if ($msg): ?>
                    <div class="banner" style="margin-bottom:12px; color:#bbf7d0; border-color:#14532d; background: rgba(20,83,45,.3);"><?php echo htmlspecialchars($msg); ?></div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (isset($_GET['err'])): ?>
                <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Preencha os dados corretamente.</div>
            <?php endif; ?>

            <?php if ($section === 'products'): ?>
                <div class="admin-header">
                    <h1 style="margin:0;">Produtos</h1>
                    <a class="btn" href="admin.php?section=product_new">Adicionar produto</a>
                </div>
                <?php $rows = db_ready() ? db_fetch_all('SELECT id, name, price, category, created_at FROM products ORDER BY created_at DESC, id DESC') : []; ?>
                <?php if (!$rows): ?>
                    <p class="muted">Nenhum produto encontrado.</p>
                    <div class="section"></div>
                    <a class="btn" href="admin.php?section=product_new">Cadastrar produto</a>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nome</th>
                                <th>Categoria</th>
                                <th class="right">Preço</th>
                                <th class="right">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?php echo (int)$r['id']; ?></td>
                                    <td><?php echo htmlspecialchars($r['name']); ?></td>
                                    <td><?php echo htmlspecialchars($r['category']); ?></td>
                                    <td class="right"><?php echo money_br($r['price']); ?></td>
                                    <td class="right">
                                        <div class="cell-actions">
                                            <a class="btn" href="admin.php?section=product_edit&id=<?php echo (int)$r['id']; ?>">Editar</a>
                                            <form method="post" action="admin.php?section=products" onsubmit="return confirm('Excluir este produto?');">
                                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                                                <input type="hidden" name="action" value="delete_product" />
                                                <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>" />
                                                <button class="btn danger" type="submit">Excluir</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="section"></div>
                    <a class="btn" href="admin.php?section=product_new">Adicionar mais produtos</a>
                <?php endif; ?>

            <?php elseif ($section === 'product_new'): ?>
                <h1>Novo produto</h1>
                <div class="card" style="padding:14px; max-width: 820px;">
                    <form method="post" action="admin.php?section=product_new" style="display:grid; gap:10px;">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                        <input type="hidden" name="action" value="create_product" />
                        <div class="grid-2">
                            <label>Nome
                                <input class="qty-input" style="width:100%;" type="text" name="name" required />
                            </label>
                            <label>Categoria
                                <input class="qty-input" style="width:100%;" type="text" name="category" required />
                            </label>
                        </div>
                        <div class="grid-2">
                            <label>Preço (ex: 1999.90)
                                <input class="qty-input" style="width:100%;" type="text" name="price" required />
                            </label>
                            <label>Imagem (URL)
                                <input class="qty-input" style="width:100%;" type="url" name="image" required />
                            </label>
                        </div>
                        <label>Descrição
                            <textarea class="input-like" name="description" required></textarea>
                        </label>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button class="btn" type="submit">Salvar</button>
                            <a class="btn secondary" href="admin.php?section=products">Cancelar</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($section === 'product_edit'): ?>
                <?php $id = (int)($_GET['id'] ?? 0); $p = db_ready() && $id>0 ? db_fetch_one('SELECT id,name,price,image,description,category FROM products WHERE id = ?', [$id]) : null; ?>
                <?php if (!$p): ?>
                    <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Produto não encontrado.</div>
                    <a class="btn secondary" href="admin.php?section=products">Voltar</a>
                <?php else: ?>
                    <h1>Editar produto #<?php echo (int)$p['id']; ?></h1>
                    <div class="card" style="padding:14px; max-width: 820px;">
                        <form method="post" action="admin.php?section=product_edit&id=<?php echo (int)$p['id']; ?>" style="display:grid; gap:10px;">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                            <input type="hidden" name="action" value="update_product" />
                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>" />
                            <div class="grid-2">
                                <label>Nome
                                    <input class="qty-input" style="width:100%;" type="text" name="name" value="<?php echo htmlspecialchars($p['name']); ?>" required />
                                </label>
                                <label>Categoria
                                    <input class="qty-input" style="width:100%;" type="text" name="category" value="<?php echo htmlspecialchars($p['category']); ?>" required />
                                </label>
                            </div>
                            <div class="grid-2">
                                <label>Preço (ex: 1999.90)
                                    <input class="qty-input" style="width:100%;" type="text" name="price" value="<?php echo htmlspecialchars($p['price']); ?>" required />
                                </label>
                                <label>Imagem (URL)
                                    <input class="qty-input" style="width:100%;" type="url" name="image" value="<?php echo htmlspecialchars($p['image']); ?>" required />
                                </label>
                            </div>
                            <label>Descrição
                                <textarea class="input-like" name="description" required><?php echo htmlspecialchars($p['description']); ?></textarea>
                            </label>
                            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                                <button class="btn" type="submit">Salvar alterações</button>
                                <a class="btn secondary" href="admin.php?section=products">Cancelar</a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <h1>Página não encontrada</h1>
                <a class="btn secondary" href="admin.php?section=products">Voltar</a>
            <?php endif; ?>
        </div>
    </section>
</main>

<footer class="footer">
    <div class="container">
        © <?php echo date('Y'); ?> ZE Shop — Administração.
    </div>
</footer>
</body>
</html>
