<?php
require_once 'config/config.php';
require_once 'includes/auth.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= APP_NAME ?></title>
    <link rel="stylesheet" href="public/style.css">
</head>
<body>
<header class="topo">
    <strong>Via Pacífica</strong>
    <nav>
        <?php if (usuarioLogado()): ?>
            <a href="dashboard.php">Painel</a>
            <a href="logout.php">Sair</a>
        <?php else: ?>
            <a href="login.php">Entrar</a>
            <a href="cadastro.php">Cadastrar</a>
        <?php endif; ?>
    </nav>
</header>

<main class="hero">
    <section>
        <span class="tag">Mediação de conflitos de trânsito</span>
        <h1>Resolver o conflito sem aumentar o conflito.</h1>
        <p>
            O Via Pacífica ajuda as partes a organizar suas versões do ocorrido
            usando princípios de Comunicação Não Violenta: observação, sentimentos,
            necessidades e pedidos.
        </p>
        <a class="botao" href="<?= usuarioLogado() ? 'dashboard.php' : 'cadastro.php' ?>">
            Começar
        </a>
    </section>

    <section class="card aviso">
        <h2>Como funciona?</h2>
        <ol>
            <li>Uma pessoa cria um caso.</li>
            <li>A outra entra usando um código.</li>
            <li>Cada parte registra sua própria versão.</li>
            <li>O sistema organiza os pontos de vista de forma neutra.</li>
            <li>As partes podem construir um pedido ou acordo.</li>
        </ol>
        <p><strong>Importante:</strong> em situação de emergência, feridos, risco imediato ou suspeita de crime, procure as autoridades e serviços competentes.</p>
    </section>
</main>
</body>
</html>
