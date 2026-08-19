<?php
require_once 'includes/auth.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();

    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 8) {
        $erro = 'Informe nome, e-mail válido e senha com pelo menos 8 caracteres.';
    } else {
        try {
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $stmt = db()->prepare("INSERT INTO usuarios (nome, email, senha) VALUES (?, ?, ?)");
            $stmt->execute([$nome, $email, $hash]);

            header('Location: login.php?cadastro=ok');
            exit;
        } catch (PDOException $e) {
            $erro = $e->getCode() === '23000'
                ? 'Este e-mail já está cadastrado.'
                : 'Não foi possível realizar o cadastro.';
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cadastro - Via Pacífica</title><link rel="stylesheet" href="public/style.css">
</head>
<body>
<main class="container">
    <div class="card">
        <h1>Criar conta</h1>
        <?php if ($erro): ?><div class="erro"><?= escapar($erro) ?></div><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= escapar(csrfToken()) ?>">
            <label>Nome
                <input name="nome" required maxlength="120">
            </label>
            <label>E-mail
                <input type="email" name="email" required maxlength="180">
            </label>
            <label>Senha
                <input type="password" name="senha" required minlength="8">
            </label>
            <button class="botao">Cadastrar</button>
        </form>
        <p><a href="login.php">Já tenho uma conta</a></p>
    </div>
</main>
</body>
</html>
