<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';
exigirLogin();

$usuario = usuarioLogado();
$casoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$casoId) {
    http_response_code(400);
    exit('Caso inválido.');
}

$caso = buscarCasoDoUsuario($casoId, $usuario['id']);
if (!$caso) {
    http_response_code(403);
    exit('Você não participa deste caso.');
}

$erro = '';
$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();

    $observacoes = trim($_POST['observacoes'] ?? '');
    $sentimentos = trim($_POST['sentimentos'] ?? '');
    $necessidades = trim($_POST['necessidades'] ?? '');
    $pedido = trim($_POST['pedido'] ?? '');

    if ($observacoes === '') {
        $erro = 'Descreva o que você observou diretamente.';
    } else {
        $stmt = db()->prepare(
            "INSERT INTO relatos (caso_id, usuario_id, observacoes, sentimentos, necessidades, pedido)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                observacoes = VALUES(observacoes),
                sentimentos = VALUES(sentimentos),
                necessidades = VALUES(necessidades),
                pedido = VALUES(pedido)"
        );
        $stmt->execute([
            $casoId, $usuario['id'], $observacoes,
            $sentimentos ?: null, $necessidades ?: null, $pedido ?: null
        ]);
        $mensagem = 'Sua versão foi registrada.';
    }
}

$stmt = db()->prepare(
    "SELECT r.*, u.nome
     FROM relatos r
     INNER JOIN usuarios u ON u.id = r.usuario_id
     WHERE r.caso_id = ?
     ORDER BY r.criado_em ASC"
);
$stmt->execute([$casoId]);
$relatos = $stmt->fetchAll();

$meuRelato = null;
foreach ($relatos as $r) {
    if ((int)$r['usuario_id'] === (int)$usuario['id']) {
        $meuRelato = $r;
        break;
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= escapar($caso['titulo']) ?> - Via Pacífica</title><link rel="stylesheet" href="public/style.css">
</head>
<body>
<header class="topo">
    <strong>Via Pacífica</strong>
    <nav><a href="dashboard.php">Painel</a><a href="logout.php">Sair</a></nav>
</header>

<main class="container">
    <p><a href="dashboard.php">← Voltar</a></p>
    <h1><?= escapar($caso['titulo']) ?></h1>
    <p>Código: <code><?= escapar($caso['codigo']) ?></code></p>

    <?php if ($erro): ?><div class="erro"><?= escapar($erro) ?></div><?php endif; ?>
    <?php if ($mensagem): ?><div class="sucesso"><?= escapar($mensagem) ?></div><?php endif; ?>

    <section class="card">
        <h2>Sua versão</h2>
        <p class="ajuda">
            Separe o fato da interpretação. Em vez de “a outra pessoa foi irresponsável”,
            tente descrever o que aconteceu de forma observável.
        </p>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= escapar(csrfToken()) ?>">

            <label>1. O que você observou?
                <textarea name="observacoes" required maxlength="5000"><?= escapar($meuRelato['observacoes'] ?? '') ?></textarea>
            </label>

            <label>2. Como você se sentiu?
                <textarea name="sentimentos" maxlength="2000" placeholder="Ex.: assustado, frustrado, preocupado..."><?= escapar($meuRelato['sentimentos'] ?? '') ?></textarea>
            </label>

            <label>3. O que era importante para você?
                <textarea name="necessidades" maxlength="2000" placeholder="Ex.: segurança, respeito, previsibilidade..."><?= escapar($meuRelato['necessidades'] ?? '') ?></textarea>
            </label>

            <label>4. Que pedido concreto você gostaria de fazer?
                <textarea name="pedido" maxlength="2000" placeholder="Ex.: conversar sem ofensas e combinar uma forma de reparar o prejuízo..."><?= escapar($meuRelato['pedido'] ?? '') ?></textarea>
            </label>

            <button class="botao">Salvar minha versão</button>
        </form>
    </section>

    <?php if (count($relatos) >= 2): ?>
        <section class="card destaque">
            <h2>Mediação</h2>
            <p>As duas partes registraram uma versão. O próximo passo é comparar necessidades e formular pedidos concretos.</p>
            <a class="botao" href="mediacao.php?id=<?= (int)$casoId ?>">Abrir mediação</a>
        </section>
    <?php else: ?>
        <section class="card">
            <h2>Aguardando a outra parte</h2>
            <p>Compartilhe o código <strong><?= escapar($caso['codigo']) ?></strong> com a outra pessoa para que ela registre sua versão.</p>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
