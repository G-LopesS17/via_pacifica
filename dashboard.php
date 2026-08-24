<?php
require_once 'includes/auth.php';
require_once 'includes/functions.php';
exigirLogin();

$usuario = usuarioLogado();
$erro = '';
$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'criar') {
        $titulo = trim($_POST['titulo'] ?? '');
        $local = trim($_POST['local'] ?? '');
        $data = trim($_POST['data_ocorrencia'] ?? '');

        if ($titulo === '') {
            $erro = 'Informe um título para o caso.';
        } else {
            do {
                $codigo = gerarCodigoCaso();
                $check = db()->prepare("SELECT id FROM casos WHERE codigo = ?");
                $check->execute([$codigo]);
            } while ($check->fetch());

            db()->beginTransaction();
            try {
                $stmt = db()->prepare(
                    "INSERT INTO casos (codigo, criado_por, titulo, local_ocorrencia, data_ocorrencia)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $stmt->execute([$codigo, $usuario['id'], $titulo, $local ?: null, $data ?: null]);
                $casoId = (int)db()->lastInsertId();

                $stmt = db()->prepare(
                    "INSERT INTO participantes (caso_id, usuario_id, papel) VALUES (?, ?, 'parte_a')"
                );
                $stmt->execute([$casoId, $usuario['id']]);

                db()->commit();
                $mensagem = "Caso criado. Código para a outra parte: {$codigo}";
            } catch (Throwable $e) {
                db()->rollBack();
                $erro = 'Não foi possível criar o caso.';
            }
        }
    }

    if ($acao === 'entrar') {
        $codigo = strtoupper(trim($_POST['codigo'] ?? ''));

        $stmt = db()->prepare("SELECT id FROM casos WHERE codigo = ?");
        $stmt->execute([$codigo]);
        $caso = $stmt->fetch();

        if (!$caso) {
            $erro = 'Código de caso não encontrado.';
        } else {
            $casoId = (int)$caso['id'];

            $stmt = db()->prepare("SELECT id FROM participantes WHERE caso_id = ? AND usuario_id = ?");
            $stmt->execute([$casoId, $usuario['id']]);

            if (!$stmt->fetch()) {
                $stmt = db()->prepare("SELECT COUNT(*) FROM participantes WHERE caso_id = ?");
                $stmt->execute([$casoId]);
                $quantidade = (int)$stmt->fetchColumn();

                if ($quantidade >= 2) {
                    $erro = 'Este caso já possui duas partes.';
                } else {
                    $stmt = db()->prepare(
                        "INSERT INTO participantes (caso_id, usuario_id, papel) VALUES (?, ?, 'parte_b')"
                    );
                    $stmt->execute([$casoId, $usuario['id']]);

                    $stmt = db()->prepare("UPDATE casos SET status = 'em_mediacao' WHERE id = ?");
                    $stmt->execute([$casoId]);

                    $mensagem = 'Você entrou no caso.';
                }
            }
        }
    }
}

$stmt = db()->prepare(
    "SELECT c.*, p.papel
     FROM casos c
     INNER JOIN participantes p ON p.caso_id = c.id
     WHERE p.usuario_id = ?
     ORDER BY c.criado_em DESC"
);
$stmt->execute([$usuario['id']]);
$casos = $stmt->fetchAll();
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Painel - Via Pacífica</title><link rel="stylesheet" href="public/style.css">
</head>
<body>
<header class="topo">
    <strong>Via Pacífica</strong>
    <nav><span><?= escapar($usuario['nome']) ?></span><a href="logout.php">Sair</a></nav>
</header>

<main class="container">
    <h1>Seu painel</h1>

    <?php if ($erro): ?><div class="erro"><?= escapar($erro) ?></div><?php endif; ?>
    <?php if ($mensagem): ?><div class="sucesso"><?= escapar($mensagem) ?></div><?php endif; ?>

    <div class="grid">
        <section class="card">
            <h2>Novo conflito</h2>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= escapar(csrfToken()) ?>">
                <input type="hidden" name="acao" value="criar">

                <label>Título
                    <input name="titulo" maxlength="150" placeholder="Ex.: Discussão após colisão" required>
                </label>
                <label>Local
                    <input name="local" maxlength="255" placeholder="Ex.: Av. Principal">
                </label>
                <label>Data e hora
                    <input type="datetime-local" name="data_ocorrencia">
                </label>
                <button class="botao">Criar caso</button>
            </form>
        </section>

        <section class="card">
            <h2>Entrar em um caso</h2>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= escapar(csrfToken()) ?>">
                <input type="hidden" name="acao" value="entrar">
                <label>Código recebido
                    <input name="codigo" maxlength="10" required placeholder="Ex.: A1B2C3D4E5">
                </label>
                <button class="botao">Entrar no caso</button>
            </form>
        </section>
    </div>

    <h2>Meus casos</h2>
    <?php if (!$casos): ?>
        <div class="card">Nenhum caso criado ou recebido ainda.</div>
    <?php else: ?>
        <?php foreach ($casos as $caso): ?>
            <article class="card caso">
                <div>
                    <h3><?= escapar($caso['titulo']) ?></h3>
                    <p>Status: <strong><?= escapar($caso['status']) ?></strong></p>
                    <p>Código: <code><?= escapar($caso['codigo']) ?></code></p>
                </div>
                <a class="botao secundario" href="caso.php?id=<?= (int)$caso['id'] ?>">Abrir</a>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
