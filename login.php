<?php
require_once 'includes/auth.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();

    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    $stmt = db()->prepare("SELECT id, nome, email, senha FROM usuarios WHERE email = ?");
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    if ($usuario && password_verify($senha, $usuario['senha'])) {
        session_regenerate_id(true);
        $_SESSION['usuario'] = [
            'id' => (int)$usuario['id'],
            'nome' => $usuario['nome'],
            'email' => $usuario['email']
        ];
        header('Location: dashboard.php');
        exit;
    }

    $erro = 'E-mail ou senha inválidos.';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Entrar - Via Pacífica</title><link rel="stylesheet" href="public/style.css">
</head>
<body>
<main class="container">
    <div class="card">
        <h1>Entrar</h1>
        <?php if (isset($_GET['cadastro'])): ?><div class="sucesso">Cadastro realizado. Agora entre.</div><?php endif; ?>
        <?php if ($erro): ?><div class="erro"><?= escapar($erro) ?></div><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= escapar(csrfToken()) ?>">
            <label>E-mail
                <input type="email" name="email" required>
            </label>
            <label>Senha
                <input type="password" name="senha" required>
            </label>
            <button class="botao">Entrar</button>
        </form>
        <p><a href="cadastro.php">Criar conta</a></p>
    </div>
</main>
</body>
</html>
