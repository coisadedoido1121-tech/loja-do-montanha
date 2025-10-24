<?php
session_start();
require_once __DIR__ . '/db.php';

// ==========================================
// ZE Shop - Eletrodomésticos (PHP + MySQL)
// - Produtos a partir do MySQL (fallback em memória se DB indisponível)
// - Busca e filtro por categoria
// - Página de detalhes do produto
// - Autenticação: registro, login e logout (password_hash)
// - CSRF em todos POSTs
// - Carrinho por sessão; checkout exige login
// - CSS externo em assets/style.css
// - Recuperação de senha (solicitação e redefinição via token)
// ==========================================

// CSRF helpers
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function csrf_token() { return $_SESSION['csrf']; }
function verify_csrf($token) { return isset($_SESSION['csrf']) && is_string($token) && hash_equals($_SESSION['csrf'], $token); }

// Produtos fallback (se DB estiver indisponível)
$fallback_products = [
    2 => [ 'id' => 2, 'name' => 'Fogão 5 Bocas Inox', 'price' => 1799.00, 'image' => 'assets/images/fogao.jpg', 'description' => 'Fogão inox com 5 bocas e acendimento automático.', 'category' => 'Fogões'],
    3 => [ 'id' => 3, 'name' => 'Micro-ondas 30L', 'price' => 699.00, 'image' => 'assets/images/microondas.jpg', 'description' => 'Micro-ondas com 10 níveis de potência e função descongelar.', 'category' => 'Cozinha'],
    4 => [ 'id' => 4, 'name' => 'Máquina de Lavar 12kg', 'price' => 2499.90, 'image' => 'assets/images/lavadora.jpg', 'description' => 'Lavadora 12kg com painel digital e diversas funções de lavagem.', 'category' => 'Lavanderia'],
    5 => [ 'id' => 5, 'name' => 'Lava-louças 14 Serviços', 'price' => 3299.00, 'image' => 'assets/images/lava_loucas.jpg', 'description' => 'Lava-louças com 6 programas e baixo consumo de água.', 'category' => 'Cozinha'],
    6 => [ 'id' => 6, 'name' => 'Aspirador de Pó 2000W', 'price' => 499.90, 'image' => 'assets/images/aspirador.jpg', 'description' => 'Aspirador potente com filtro HEPA e acessórios.', 'category' => 'Limpeza'],
    7 => [ 'id' => 7, 'name' => 'Ar-Condicionado Split 12000 BTUs', 'price' => 2599.90, 'image' => 'assets/images/ar.jpg', 'description' => 'Split 12000 BTUs com função inverter e controle remoto.', 'category' => 'Climatização'],
    8 => [ 'id' => 8, 'name' => 'Forno Elétrico 45L', 'price' => 899.00, 'image' => 'assets/images/forno.jpg', 'description' => 'Forno elétrico com timer e controle de temperatura.', 'category' => 'Cozinha'],
];

// Carrinho (sessão)
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = []; // [product_id => qty]
}

// Helpers gerais
function money_br($value) { return 'R$ ' . number_format($value, 2, ',', '.'); }
function current_user() { return $_SESSION['user'] ?? null; }
function user_is_admin(): bool {
    $u = current_user();
    if (!$u) { return false; }
    if (!db_ready()) { return false; }
    $row = db_fetch_one('SELECT is_admin FROM users WHERE id = ?', [$u['id']]);
    return $row && (int)$row['is_admin'] === 1;
}

// Acesso a produtos (DB primeiro; fallback em memória)
function get_categories() {
    if (db_ready()) {
        $rows = db_fetch_all('SELECT DISTINCT category FROM products ORDER BY category ASC');
        return array_map(fn($r) => $r['category'], $rows);
    }
    global $fallback_products; $cats = [];
    foreach ($fallback_products as $p) { $cats[$p['category']] = true; }
    ksort($cats); return array_keys($cats);
}

function filter_products($search, $cat) {
    if (db_ready()) {
        $sql = 'SELECT id,name,price,image,description,category FROM products WHERE 1';
        $params = [];
        if ($search !== '') { $sql .= ' AND (name LIKE ? OR description LIKE ?)'; $like = '%'.$search.'%'; $params[]=$like; $params[]=$like; }
        if ($cat !== '') { $sql .= ' AND category = ?'; $params[] = $cat; }
        $sql .= ' ORDER BY created_at DESC, id DESC';
        return db_fetch_all($sql, $params);
    }
    global $fallback_products; $out = [];
    foreach ($fallback_products as $p) {
        $ok = true;
        if ($search !== '') {
            $hay = mb_strtolower($p['name'] . ' ' . $p['description']);
            $needle = mb_strtolower($search);
            $ok = $ok && (strpos($hay, $needle) !== false);
        }
        if ($ok && $cat !== '') { $ok = $p['category'] === $cat; }
        if ($ok) { $out[] = $p; }
    }
    return $out;
}

function get_product($id) {
    if (db_ready()) {
        return db_fetch_one('SELECT id,name,price,image,description,category FROM products WHERE id = ?', [$id]);
    }
    global $fallback_products; return $fallback_products[$id] ?? null;
}

// Carrinho helpers
function cart_add($id, $qty = 1) {
    if ($qty < 1) { $qty = 1; }
    if (!get_product($id)) { return; }
    if (!isset($_SESSION['cart'][$id])) { $_SESSION['cart'][$id] = 0; }
    $_SESSION['cart'][$id] += $qty;
}
function cart_update($id, $qty) {
    if (!get_product($id)) { return; }
    if ($qty <= 0) { unset($_SESSION['cart'][$id]); } else { $_SESSION['cart'][$id] = $qty; }
}
function cart_remove($id) { unset($_SESSION['cart'][$id]); }
function cart_clear() { $_SESSION['cart'] = []; }
function cart_items() {
    $items = [];
    foreach ($_SESSION['cart'] as $id => $qty) {
        $p = get_product($id);
        if ($p) { $p['qty'] = $qty; $p['subtotal'] = $p['price'] * $qty; $items[] = $p; }
    }
    return $items;
}
function cart_count() { $count = 0; foreach ($_SESSION['cart'] as $qty) { $count += $qty; } return $count; }
function cart_total() { $total = 0.0; foreach (cart_items() as $item) { $total += $item['subtotal']; } return $total; }

// Busca e filtro (GET)
$search = trim($_GET['s'] ?? '');
$filter_category = trim($_GET['cat'] ?? '');

// Router
$page = isset($_GET['page']) ? $_GET['page'] : 'home';

// Ações (somente POST com CSRF)
$action = $_POST['action'] ?? null;
if ($action) {
    $token = $_POST['csrf'] ?? '';
    if (!verify_csrf($token)) {
        http_response_code(400);
        echo 'Falha de validação do formulário (CSRF inválido).';
        exit;
    }

    if ($action === 'register') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass = (string)($_POST['password'] ?? '');
        $next = $_POST['next'] ?? '';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
            header('Location: index.php?page=register&err=invalid'); exit;
        }
        if (!db_ready()) { header('Location: index.php?page=register&err=db'); exit; }
        $exists = db_fetch_one('SELECT id FROM users WHERE email = ?', [$email]);
        if ($exists) { header('Location: index.php?page=register&err=exists'); exit; }
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        db_exec('INSERT INTO users (name, email, password_hash) VALUES (?,?,?)', [$name, $email, $hash]);
        $uid = db_last_id();
        $_SESSION['user'] = ['id' => (int)$uid, 'name' => $name, 'email' => $email];
        header('Location: ' . ($next !== '' ? $next : 'index.php'));
        exit;
    }

    if ($action === 'login') {
        $email = trim($_POST['email'] ?? '');
        $pass = (string)($_POST['password'] ?? '');
        $next = $_POST['next'] ?? '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $pass === '') {
            header('Location: index.php?page=login&err=invalid'); exit;
        }
        if (!db_ready()) { header('Location: index.php?page=login&err=db'); exit; }
        $user = db_fetch_one('SELECT id,name,email,password_hash FROM users WHERE email = ?', [$email]);
        if (!$user || !password_verify($pass, $user['password_hash'])) {
            header('Location: index.php?page=login&err=auth'); exit;
        }
        $_SESSION['user'] = ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email']];
        header('Location: ' . ($next !== '' ? $next : 'index.php'));
        exit;
    }

    // Solicitação de recuperação de senha (gera link)
    if ($action === 'forgot') {
        $email = trim($_POST['email'] ?? '');
        // Resposta indiferente por segurança
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            header('Location: index.php?page=forgot&sent=1'); exit;
        }
        if (!db_ready()) { header('Location: index.php?page=forgot&sent=1'); exit; }
        $user = db_fetch_one('SELECT id,email FROM users WHERE email = ?', [$email]);
        if ($user) {
            $selector = bin2hex(random_bytes(8));
            $verifier = bin2hex(random_bytes(32));
            $hash = password_hash($verifier, PASSWORD_DEFAULT);
            $expires = date('Y-m-d H:i:s', time() + 3600); // 1h
            db_exec('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);
            db_exec('INSERT INTO password_resets (user_id, selector, token_hash, expires_at) VALUES (?,?,?,?)', [$user['id'], $selector, $hash, $expires]);
            $link = 'index.php?page=reset&selector=' . urlencode($selector) . '&token=' . urlencode($verifier);
            // Em ambiente de desenvolvimento, expõe o link via sessão
            $_SESSION['reset_debug_link'] = $link;
        }
        header('Location: index.php?page=forgot&sent=1');
        exit;
    }

    // Redefinição de senha a partir de link (token)
    if ($action === 'reset_password') {
        $selector = trim($_POST['selector'] ?? '');
        $verifier = trim($_POST['token'] ?? '');
        $newpass = (string)($_POST['password'] ?? '');
        if ($selector === '' || $verifier === '' || strlen($newpass) < 6) {
            header('Location: index.php?page=reset&selector=' . urlencode($selector) . '&token=' . urlencode($verifier) . '&err=1'); exit;
        }
        if (!db_ready()) { header('Location: index.php?page=reset&selector=' . urlencode($selector) . '&token=' . urlencode($verifier) . '&err=1'); exit; }
        $row = db_fetch_one('SELECT id, user_id, token_hash, expires_at FROM password_resets WHERE selector = ?', [$selector]);
        $ok = $row && strtotime($row['expires_at']) >= time() && password_verify($verifier, $row['token_hash']);
        if (!$ok) {
            header('Location: index.php?page=reset&selector=' . urlencode($selector) . '&token=' . urlencode($verifier) . '&err=1'); exit;
        }
        $hash = password_hash($newpass, PASSWORD_DEFAULT);
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $row['user_id']]);
        db_exec('DELETE FROM password_resets WHERE user_id = ?', [$row['user_id']]);
        header('Location: index.php?page=login&ok=reset');
        exit;
    }

    if ($action === 'logout') {
        unset($_SESSION['user']);
        header('Location: index.php');
        exit;
    }

    if ($action === 'add') {
        $id = (int)($_POST['id'] ?? 0);
        $qty = (int)($_POST['qty'] ?? 1);
        cart_add($id, $qty);
        header('Location: index.php');
        exit;
    }
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $qty = (int)($_POST['qty'] ?? 1);
        cart_update($id, $qty);
        header('Location: index.php?page=cart');
        exit;
    }
    if ($action === 'remove') {
        $id = (int)($_POST['id'] ?? 0);
        cart_remove($id);
        header('Location: index.php?page=cart');
        exit;
    }
    if ($action === 'clear') {
        cart_clear();
        header('Location: index.php?page=cart');
        exit;
    }
    if ($action === 'place_order') {
        if (!current_user()) { header('Location: index.php?page=login&next=' . urlencode('index.php?page=checkout')); exit; }
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $endereco = trim($_POST['endereco'] ?? '');
        $pagamento = trim($_POST['pagamento'] ?? '');

        if ($nome === '' || $email === '' || $endereco === '' || $pagamento === '') {
            header('Location: index.php?page=checkout&err=1');
            exit;
        }
        $order_id = 'PED' . date('YmdHis');
        cart_clear();
        header('Location: index.php?page=success&order=' . urlencode($order_id) . '&nome=' . urlencode($nome));
        exit;
    }
}

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Loja de Eletrodomésticos</title>
    <link rel="stylesheet" href="assets/style.css" />
</head>
<body>
<header>
    <div class="container nav">
        <div class="brand"><a href="index.php">ZE <span>Shop</span></a></div>
        <nav class="menu">
            <a class="pill" href="index.php">Início</a>
            <a class="pill" href="index.php?page=cart">Carrinho (<?php echo cart_count(); ?>)</a>
            <?php if (user_is_admin()): ?>
                <a class="pill" href="admin.php">ZE Admin</a>
            <?php endif; ?>
        </nav>
        <form method="get" action="index.php" class="menu" style="margin-left:auto;">
            <input type="hidden" name="page" value="home" />
            <input class="input" type="search" name="s" placeholder="Buscar produtos..." value="<?php echo htmlspecialchars($search); ?>" />
            <select class="select" name="cat">
                <option value="">Todas as categorias</option>
                <?php foreach (get_categories() as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $filter_category===$cat?'selected':''; ?>><?php echo htmlspecialchars($cat); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn" type="submit">Filtrar</button>
        </form>
        <div class="menu">
            <?php if (current_user()): $u = current_user(); ?>
                <span class="pill">Olá, <?php echo htmlspecialchars($u['name']); ?></span>
                <form method="post" action="index.php">
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                    <input type="hidden" name="action" value="logout" />
                    <button class="btn secondary" type="submit">Sair</button>
                </form>
            <?php else: ?>
                <a class="pill" href="index.php?page=login">Entrar</a>
                <a class="pill" href="index.php?page=register">Criar conta</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <section class="hero">
        <div class="container">
            <?php if (!db_ready()): ?>
                <div class="banner" style="margin-bottom:12px;">Aviso: conexão com banco indisponível. Exibindo dados de exemplo. <?php echo htmlspecialchars((string)db_error()); ?></div>
            <?php endif; ?>

            <?php if ($page === 'home'): ?>
                <h1>Eletrodomésticos com ofertas imperdíveis</h1>
                <p>Qualidade, garantia e entrega rápida para sua casa.</p>
                <div class="section"></div>
                <?php $list = filter_products($search, $filter_category); ?>
                <div class="muted" style="margin-bottom:8px;">
                    Exibindo <?php echo count($list); ?> produto(s)
                    <?php if ($search !== ''): ?>para "<?php echo htmlspecialchars($search); ?>"<?php endif; ?>
                    <?php if ($filter_category !== ''): ?> na categoria "<?php echo htmlspecialchars($filter_category); ?>"<?php endif; ?>.
                </div>
                <div class="grid">
                    <?php foreach ($list as $p): ?>
                        <article class="card">
                            <a href="index.php?page=product&id=<?php echo (int)$p['id']; ?>">
                                <img src="<?php echo htmlspecialchars($p['image']); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" loading="lazy" />
                            </a>
                            <div class="card-body">
                                <div class="tag"><?php echo htmlspecialchars($p['category']); ?></div>
                                <a class="title" href="index.php?page=product&id=<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></a>
                                <div class="desc"><?php echo htmlspecialchars($p['description']); ?></div>
                                <div class="row">
                                    <div class="price"><?php echo money_br($p['price']); ?></div>
                                    <form method="post" action="index.php">
                                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                                        <input type="hidden" name="action" value="add" />
                                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>" />
                                        <input class="qty-input" type="number" min="1" value="1" name="qty" />
                                        <button class="btn" type="submit">Adicionar</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

            <?php elseif ($page === 'product'): ?>
                <?php $pid = (int)($_GET['id'] ?? 0); $prod = get_product($pid); ?>
                <?php if (!$prod): ?>
                    <h1>Produto não encontrado</h1>
                    <a class="btn secondary" href="index.php">Voltar</a>
                <?php else: ?>
                    <div class="crumb"><a href="index.php">Início</a> › <a href="index.php?cat=<?php echo urlencode($prod['category']); ?>&s="><?php echo htmlspecialchars($prod['category']); ?></a> › <?php echo htmlspecialchars($prod['name']); ?></div>
                    <div class="product-hero">
                        <img src="<?php echo htmlspecialchars($prod['image']); ?>" alt="<?php echo htmlspecialchars($prod['name']); ?>" />
                        <div>
                            <h1 style="margin-top:0;"><?php echo htmlspecialchars($prod['name']); ?></h1>
                            <div class="tag">Categoria: <?php echo htmlspecialchars($prod['category']); ?></div>
                            <p class="desc" style="margin-top:6px;"><?php echo htmlspecialchars($prod['description']); ?></p>
                            <div class="price" style="font-size:22px; margin: 8px 0 12px; "><?php echo money_br($prod['price']); ?></div>
                            <form method="post" action="index.php?page=product&id=<?php echo (int)$prod['id']; ?>" style="display:flex; gap:8px; align-items:center;">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                                <input type="hidden" name="action" value="add" />
                                <input type="hidden" name="id" value="<?php echo (int)$prod['id']; ?>" />
                                <input class="qty-input" type="number" min="1" value="1" name="qty" />
                                <button class="btn" type="submit">Adicionar ao carrinho</button>
                                <a class="btn secondary" href="index.php">Voltar à loja</a>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

            <?php elseif ($page === 'cart'): ?>
                <h1>Seu Carrinho</h1>
                <?php $items = cart_items(); if (!$items): ?>
                    <p class="muted">Seu carrinho está vazio.</p>
                    <div class="section"></div>
                    <a class="btn secondary" href="index.php">Continuar comprando</a>
                <?php else: ?>
                    <div class="banner">Dica: altere a quantidade e clique em Atualizar.</div>
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th>Produto</th>
                                <th>Preço</th>
                                <th>Quantidade</th>
                                <th class="right">Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($it['name']); ?></strong>
                                        <div class="muted" style="font-size:12px;">Categoria: <?php echo htmlspecialchars($it['category']); ?></div>
                                    </td>
                                    <td><?php echo money_br($it['price']); ?></td>
                                    <td>
                                        <form method="post" action="index.php?page=cart" style="display:flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                                            <input type="hidden" name="action" value="update" />
                                            <input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>" />
                                            <input class="qty-input" type="number" min="0" name="qty" value="<?php echo (int)$it['qty']; ?>" />
                                            <button class="btn" type="submit">Atualizar</button>
                                        </form>
                                    </td>
                                    <td class="right"><?php echo money_br($it['subtotal']); ?></td>
                                    <td class="right">
                                        <form method="post" action="index.php?page=cart" onsubmit="return confirm('Remover este item?');">
                                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                                            <input type="hidden" name="action" value="remove" />
                                            <input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>" />
                                            <button class="btn danger" type="submit">Remover</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" class="right"><strong>Total</strong></td>
                                <td class="right"><strong><?php echo money_br(cart_total()); ?></strong></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div class="section" style="display:flex; gap:10px; flex-wrap:wrap;">
                        <a class="btn secondary" href="index.php">Continuar comprando</a>
                        <form method="post" action="index.php?page=cart" onsubmit="return confirm('Tem certeza que deseja limpar o carrinho?');">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                            <input type="hidden" name="action" value="clear" />
                            <button class="btn danger" type="submit">Limpar carrinho</button>
                        </form>
                        <a class="btn" href="index.php?page=checkout">Finalizar compra</a>
                    </div>
                <?php endif; ?>

            <?php elseif ($page === 'checkout'): ?>
                <h1>Checkout</h1>
                <?php if (!current_user()): ?>
                    <div class="banner" style="margin-bottom:12px;">Você precisa estar logado para finalizar a compra.</div>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <a class="btn" href="index.php?page=login&next=<?php echo urlencode('index.php?page=checkout'); ?>">Entrar</a>
                        <a class="btn secondary" href="index.php?page=register&next=<?php echo urlencode('index.php?page=checkout'); ?>">Criar conta</a>
                        <a class="btn secondary" href="index.php?page=cart">Voltar ao carrinho</a>
                    </div>
                <?php else: ?>
                    <?php $items = cart_items(); if (!$items): ?>
                        <p class="muted">Seu carrinho está vazio.</p>
                        <a class="btn secondary" href="index.php">Voltar à loja</a>
                    <?php else: ?>
                        <?php if (isset($_GET['err'])): ?>
                            <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Preencha todos os campos corretamente.</div>
                        <?php else: ?>
                            <div class="banner" style="margin-bottom:12px;">Preencha seus dados para finalizar a compra.</div>
                        <?php endif; ?>
                        <div style="display:grid; grid-template-columns: 1fr; gap:16px;">
                            <div class="card" style="padding:14px;">
                                <h3>Resumo do pedido</h3>
                                <table class="cart-table">
                                    <tbody>
                                    <?php foreach ($items as $it): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($it['name']); ?> (x<?php echo (int)$it['qty']; ?>)</td>
                                            <td class="right"><?php echo money_br($it['subtotal']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td class="right"><strong>Total</strong></td>
                                            <td class="right"><strong><?php echo money_br(cart_total()); ?></strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <div class="card" style="padding:14px;">
                                <h3>Dados do cliente</h3>
                                <form method="post" action="index.php?page=checkout">
                                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                                    <input type="hidden" name="action" value="place_order" />
                                    <div style="display:grid; gap:10px;">
                                        <label>Nome
                                            <input class="qty-input" style="width: 100%;" type="text" name="nome" value="<?php echo htmlspecialchars(current_user()['name']); ?>" required />
                                        </label>
                                        <label>E-mail
                                            <input class="qty-input" style="width: 100%;" type="email" name="email" value="<?php echo htmlspecialchars(current_user()['email']); ?>" required />
                                        </label>
                                        <label>Endereço de entrega
                                            <input class="qty-input" style="width: 100%;" type="text" name="endereco" required />
                                        </label>
                                        <label>Método de pagamento
                                            <select class="qty-input" name="pagamento" required>
                                                <option value="pix">PIX</option>
                                                <option value="cartao">Cartão de Crédito</option>
                                                <option value="boleto">Boleto</option>
                                            </select>
                                        </label>
                                        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:6px;">
                                            <a class="btn secondary" href="index.php?page=cart">Voltar ao carrinho</a>
                                            <button class="btn" type="submit">Finalizar pedido</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif ($page === 'login'): ?>
                <h1>Entrar</h1>
                <?php if (isset($_GET['ok']) && $_GET['ok'] === 'reset'): ?>
                    <div class="banner" style="margin-bottom:12px; color:#bbf7d0; border-color:#14532d; background: rgba(20,83,45,.3);">Senha redefinida. Faça login com sua nova senha.</div>
                <?php endif; ?>
                <?php if (isset($_GET['err'])): ?>
                    <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">
                        <?php 
                            $e = $_GET['err']; 
                            echo $e==='auth' ? 'E-mail ou senha inválidos.' : ($e==='db' ? 'Banco de dados indisponível.' : 'Preencha os dados corretamente.');
                        ?>
                    </div>
                <?php endif; ?>
                <div class="card" style="padding:14px; max-width: 520px;">
                    <form method="post" action="index.php?page=login" style="display:grid; gap:10px;">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                        <input type="hidden" name="action" value="login" />
                        <input type="hidden" name="next" value="<?php echo htmlspecialchars($_GET['next'] ?? ''); ?>" />
                        <label>E-mail
                            <input class="qty-input" style="width: 100%;" type="email" name="email" required />
                        </label>
                        <label>Senha
                            <input class="qty-input" style="width: 100%;" type="password" name="password" required />
                        </label>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button class="btn" type="submit">Entrar</button>
                            <a class="btn secondary" href="index.php?page=register">Criar conta</a>
                            <a class="btn secondary" href="index.php?page=forgot">Esqueci minha senha</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($page === 'forgot'): ?>
                <h1>Recuperar senha</h1>
                <?php if (isset($_GET['sent'])): ?>
                    <div class="banner" style="margin-bottom:12px;">Se este e-mail estiver cadastrado, enviaremos um link para redefinição.
                        <?php if (isset($_SESSION['reset_debug_link'])) { echo ' Para desenvolvimento: <a href="' . htmlspecialchars($_SESSION['reset_debug_link']) . '">abrir link de redefinição</a>.'; unset($_SESSION['reset_debug_link']); } ?>
                    </div>
                <?php else: ?>
                    <div class="banner" style="margin-bottom:12px;">Informe seu e-mail para receber o link de redefinição.</div>
                <?php endif; ?>
                <div class="card" style="padding:14px; max-width: 520px;">
                    <form method="post" action="index.php?page=forgot" style="display:grid; gap:10px;">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                        <input type="hidden" name="action" value="forgot" />
                        <label>E-mail
                            <input class="qty-input" style="width: 100%;" type="email" name="email" required />
                        </label>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button class="btn" type="submit">Enviar</button>
                            <a class="btn secondary" href="index.php?page=login">Voltar ao login</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($page === 'reset'): ?>
                <h1>Redefinir senha</h1>
                <?php 
                    $selector = trim($_GET['selector'] ?? '');
                    $token = trim($_GET['token'] ?? '');
                    $invalid = ($selector === '' || $token === '');
                ?>
                <?php if ($invalid): ?>
                    <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Link inválido.</div>
                    <a class="btn secondary" href="index.php?page=forgot">Solicitar novo link</a>
                <?php else: ?>
                    <?php if (isset($_GET['err'])): ?>
                        <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">Falha ao redefinir. Verifique o link e tente novamente.</div>
                    <?php else: ?>
                        <div class="banner" style="margin-bottom:12px;">Defina uma nova senha (mínimo 6 caracteres).</div>
                    <?php endif; ?>
                    <div class="card" style="padding:14px; max-width: 520px;">
                        <form method="post" action="index.php?page=reset" style="display:grid; gap:10px;">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                            <input type="hidden" name="action" value="reset_password" />
                            <input type="hidden" name="selector" value="<?php echo htmlspecialchars($selector); ?>" />
                            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>" />
                            <label>Nova senha
                                <input class="qty-input" style="width: 100%;" type="password" name="password" minlength="6" required />
                            </label>
                            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                                <button class="btn" type="submit">Redefinir senha</button>
                                <a class="btn secondary" href="index.php?page=login">Cancelar</a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

            <?php elseif ($page === 'register'): ?>
                <h1>Criar conta</h1>
                <?php if (isset($_GET['err'])): ?>
                    <div class="banner" style="margin-bottom:12px; color:#fecaca; border-color:#7f1d1d; background: rgba(127,29,29,.25);">
                        <?php 
                            $e = $_GET['err']; 
                            echo $e==='exists' ? 'Este e-mail já está cadastrado.' : ($e==='db' ? 'Banco de dados indisponível.' : 'Preencha os dados corretamente (senha mínimo 6 caracteres).');
                        ?>
                    </div>
                <?php endif; ?>
                <div class="card" style="padding:14px; max-width: 520px;">
                    <form method="post" action="index.php?page=register" style="display:grid; gap:10px;">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
                        <input type="hidden" name="action" value="register" />
                        <input type="hidden" name="next" value="<?php echo htmlspecialchars($_GET['next'] ?? ''); ?>" />
                        <label>Nome
                            <input class="qty-input" style="width: 100%;" type="text" name="name" required />
                        </label>
                        <label>E-mail
                            <input class="qty-input" style="width: 100%;" type="email" name="email" required />
                        </label>
                        <label>Senha
                            <input class="qty-input" style="width: 100%;" type="password" name="password" minlength="6" required />
                        </label>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button class="btn" type="submit">Cadastrar</button>
                            <a class="btn secondary" href="index.php?page=login">Já tenho conta</a>
                        </div>
                    </form>
                </div>

            <?php elseif ($page === 'success'): ?>
                <div class="success">
                    <strong>Pedido realizado!</strong><br />
                    Obrigado<?php echo isset($_GET['nome']) && $_GET['nome'] !== '' ? ', ' . htmlspecialchars($_GET['nome']) : ''; ?>.
                </div>
                <div class="section"></div>
                <p>Número do pedido: <strong><?php echo htmlspecialchars($_GET['order'] ?? ''); ?></strong></p>
                <a class="btn" href="index.php">Voltar à loja</a>

            <?php else: ?>
                <h1>Página não encontrada</h1>
                <a class="btn secondary" href="index.php">Voltar</a>
            <?php endif; ?>
        </div>
    </section>
</main>

<footer class="footer">
    <div class="container">
        © <?php echo date('Y'); ?> ZE Shop — Eletrodomésticos com os melhores preços.
    </div>
</footer>
</body>
</html>
