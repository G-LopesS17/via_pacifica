<?php

require_once 'includes/auth.php';
require_once 'includes/functions.php';

exigirLogin();

$usuario = usuarioLogado();

$casoId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$casoId) {
    http_response_code(400);
    exit('Caso inválido.');
}

/*
|--------------------------------------------------------------------------
| Verifica se o usuário participa do caso
|--------------------------------------------------------------------------
*/

$caso = buscarCasoDoUsuario(
    $casoId,
    $usuario['id']
);

if (!$caso) {
    http_response_code(403);
    exit('Você não participa deste caso.');
}

$erro = '';
$mensagem = '';

/*
|--------------------------------------------------------------------------
| VERIFICAÇÃO DAS DUAS TESES
|--------------------------------------------------------------------------
| A proposta somente fica disponível quando Parte A e Parte B já enviaram
| pelo menos um relato/tese. O JOIN com participantes impede que dois
| relatos da mesma pessoa sejam considerados como as duas visões.
|--------------------------------------------------------------------------
*/

$stmt = db()->prepare(
    "SELECT COUNT(DISTINCT p.papel)
     FROM participantes p
     INNER JOIN relatos r
        ON r.caso_id = p.caso_id
       AND r.usuario_id = p.usuario_id
     WHERE p.caso_id = ?
       AND p.papel IN ('parte_a', 'parte_b')"
);

$stmt->execute([$casoId]);
$tesesEnviadas = (int) $stmt->fetchColumn();
$ambasTesesEnviadas = ($tesesEnviadas === 2);

/*
|--------------------------------------------------------------------------
| PROCESSAMENTO DAS AÇÕES
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    validarCsrf();

    $acao = $_POST['acao'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | CRIAR NOVA PROPOSTA DE ACORDO
    |--------------------------------------------------------------------------
    */

    if ($acao === 'propor_acordo') {

        if (
            $caso['status'] === 'resolvido' ||
            $caso['status'] === 'encerrado'
        ) {

            $erro = 'Este conflito já foi resolvido ou encerrado.';
        } elseif (!$ambasTesesEnviadas) {

            $erro =
                'A proposta de acordo só pode ser criada depois '
                . 'que as duas partes enviarem suas teses.';
        } else {

            $textoAcordo = trim(
                $_POST['texto_acordo'] ?? ''
            );

            if ($textoAcordo === '') {

                $erro = 'Escreva uma proposta de acordo.';
            } else {

                /*
                | Verifica se já existe uma proposta aguardando resposta.
                | Propostas recusadas não são apagadas e podem gerar uma nova.
                */
                $stmt = db()->prepare(
                    "SELECT id
                     FROM acordos
                     WHERE caso_id = ?
                       AND status = 'pendente'
                     ORDER BY id DESC
                     LIMIT 1"
                );

                $stmt->execute([$casoId]);
                $acordoPendente = $stmt->fetch();

                if ($acordoPendente) {

                    $erro =
                        'Já existe uma proposta aguardando a resposta '
                        . 'das partes. Recuse-a ou aceite-a antes de criar outra.';
                } else {

                    db()->beginTransaction();

                    try {

                        /*
                        | Cada proposta fica registrada separadamente.
                        | A proposta anterior NÃO é mais excluída.
                        */
                        $stmt = db()->prepare(
                            "INSERT INTO acordos
                            (
                                caso_id,
                                proposto_por,
                                texto,
                                aceite_a,
                                aceite_b,
                                status
                            )
                            VALUES (?, ?, ?, FALSE, FALSE, 'pendente')"
                        );

                        $stmt->execute([
                            $casoId,
                            $usuario['id'],
                            $textoAcordo
                        ]);

                        $stmt = db()->prepare(
                            "UPDATE casos
                             SET status = 'acordo_proposto'
                             WHERE id = ?"
                        );

                        $stmt->execute([$casoId]);

                        db()->commit();

                        $mensagem =
                            'Nova proposta de acordo criada com sucesso. '
                            . 'As duas partes podem analisá-la agora.';
                    } catch (Throwable $e) {

                        if (db()->inTransaction()) {
                            db()->rollBack();
                        }

                        $erro =
                            'Não foi possível criar a proposta de acordo.';
                    }
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ACEITAR ACORDO
    |--------------------------------------------------------------------------
    */

    if ($acao === 'aceitar_acordo') {

        $stmt = db()->prepare(
            "SELECT *
             FROM acordos
             WHERE caso_id = ?
               AND status = 'pendente'
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute([$casoId]);
        $acordoAtual = $stmt->fetch();

        if (!$acordoAtual) {

            $erro =
                'Não existe uma proposta aguardando aceite.';
        } else {

            $stmt = db()->prepare(
                "SELECT papel
                 FROM participantes
                 WHERE caso_id = ?
                   AND usuario_id = ?"
            );

            $stmt->execute([
                $casoId,
                $usuario['id']
            ]);

            $participante = $stmt->fetch();

            if (!$participante) {

                $erro = 'Você não participa deste caso.';
            } else {

                db()->beginTransaction();

                try {

                    if ($participante['papel'] === 'parte_a') {

                        $stmt = db()->prepare(
                            "UPDATE acordos
                             SET
                                aceite_a = TRUE,
                                aceito_a_em = CURRENT_TIMESTAMP
                             WHERE id = ?
                               AND status = 'pendente'"
                        );
                    } elseif ($participante['papel'] === 'parte_b') {

                        $stmt = db()->prepare(
                            "UPDATE acordos
                             SET
                                aceite_b = TRUE,
                                aceito_b_em = CURRENT_TIMESTAMP
                             WHERE id = ?
                               AND status = 'pendente'"
                        );
                    } else {

                        throw new RuntimeException(
                            'Papel de participante inválido.'
                        );
                    }

                    $stmt->execute([$acordoAtual['id']]);

                    $stmt = db()->prepare(
                        "SELECT aceite_a, aceite_b
                         FROM acordos
                         WHERE id = ?"
                    );

                    $stmt->execute([$acordoAtual['id']]);
                    $estado = $stmt->fetch();

                    if (
                        $estado &&
                        (bool) $estado['aceite_a'] &&
                        (bool) $estado['aceite_b']
                    ) {

                        $stmt = db()->prepare(
                            "UPDATE acordos
                             SET status = 'aceito'
                             WHERE id = ?"
                        );

                        $stmt->execute([$acordoAtual['id']]);

                        $stmt = db()->prepare(
                            "UPDATE casos
                             SET status = 'resolvido'
                             WHERE id = ?"
                        );

                        $stmt->execute([$casoId]);

                        $mensagem =
                            'As duas partes aceitaram a proposta. '
                            . 'O conflito foi resolvido.';
                    } else {

                        db()->commit();

                        $mensagem =
                            'Seu aceite foi registrado. '
                            . 'Agora aguardamos a outra parte.';

                        $caso = buscarCasoDoUsuario(
                            $casoId,
                            $usuario['id']
                        );
                    }

                    if (db()->inTransaction()) {
                        db()->commit();
                    }
                } catch (Throwable $e) {

                    if (db()->inTransaction()) {
                        db()->rollBack();
                    }

                    $erro =
                        'Não foi possível registrar o aceite da proposta.';
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | RECUSAR ACORDO
    |--------------------------------------------------------------------------
    | A recusa não encerra o conflito. Ela apenas finaliza a proposta atual,
    | mantendo-a no histórico, e libera a criação de uma nova proposta.
    |--------------------------------------------------------------------------
    */

    if ($acao === 'recusar_acordo') {

        $stmt = db()->prepare(
            "SELECT *
             FROM acordos
             WHERE caso_id = ?
               AND status = 'pendente'
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute([$casoId]);
        $acordoAtual = $stmt->fetch();

        if (!$acordoAtual) {

            $erro =
                'Não existe uma proposta aguardando recusa ou aceite.';
        } else {

            $stmt = db()->prepare(
                "SELECT papel
                 FROM participantes
                 WHERE caso_id = ?
                   AND usuario_id = ?"
            );

            $stmt->execute([
                $casoId,
                $usuario['id']
            ]);

            $participante = $stmt->fetch();

            if (!$participante) {

                $erro = 'Você não participa deste caso.';
            } else {

                $motivoRecusa = trim(
                    $_POST['motivo_recusa'] ?? ''
                );

                if (mb_strlen($motivoRecusa) > 2000) {
                    $erro = 'O motivo da recusa deve ter no máximo 2000 caracteres.';
                } else {

                    $stmt = db()->prepare(
                        "UPDATE acordos
                         SET
                            status = 'recusado',
                            recusado_por = ?,
                            recusado_em = CURRENT_TIMESTAMP,
                            motivo_recusa = ?
                         WHERE id = ?
                           AND status = 'pendente'"
                    );

                    $stmt->execute([
                        $usuario['id'],
                        $motivoRecusa !== '' ? $motivoRecusa : null,
                        $acordoAtual['id']
                    ]);

                    /*
                    | O status do caso permanece em acordo_proposto para não
                    | depender de novos valores no ENUM/status existente.
                    | A ausência de uma proposta 'pendente' significa que a
                    | negociação está liberada para uma nova proposta.
                    */
                    $stmt = db()->prepare(
                        "UPDATE casos
                         SET status = 'acordo_proposto'
                         WHERE id = ?
                           AND status NOT IN ('resolvido', 'encerrado')"
                    );

                    $stmt->execute([$casoId]);

                    $mensagem =
                        'Proposta recusada. Ela foi mantida no histórico '
                        . 'e uma nova proposta pode ser formulada.';
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ENCERRAR CONFLITO
    |--------------------------------------------------------------------------
    */

    if ($acao === 'encerrar') {

        $stmt = db()->prepare(
            "SELECT *
             FROM acordos
             WHERE caso_id = ?
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute([$casoId]);
        $acordo = $stmt->fetch();

        if (!$acordo) {

            $erro = 'Não existe acordo neste conflito.';
        } elseif (
            $acordo['status'] !== 'aceito' ||
            !$acordo['aceite_a'] ||
            !$acordo['aceite_b']
        ) {

            $erro =
                'O conflito só pode ser encerrado depois que as duas '
                . 'partes aceitarem a mesma proposta.';
        } elseif ($caso['status'] !== 'resolvido') {

            $erro =
                'O conflito ainda não está pronto para encerramento.';
        } else {

            $stmt = db()->prepare(
                "UPDATE casos
                 SET
                    status = 'encerrado',
                    encerrado_em = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );

            $stmt->execute([$casoId]);

            $mensagem = 'Conflito encerrado com sucesso.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| RECARREGA O CASO
|--------------------------------------------------------------------------
*/

$caso = buscarCasoDoUsuario(
    $casoId,
    $usuario['id']
);

/*
|--------------------------------------------------------------------------
| BUSCA RELATOS / TESES
|--------------------------------------------------------------------------
*/

$stmt = db()->prepare(
    "SELECT
        r.*,
        u.nome
     FROM relatos r
     INNER JOIN usuarios u
        ON u.id = r.usuario_id
     WHERE r.caso_id = ?
     ORDER BY r.criado_em ASC"
);

$stmt->execute([$casoId]);
$relatos = $stmt->fetchAll();

/*
| Recalcula a confirmação das duas visões após qualquer POST.
*/

$stmt = db()->prepare(
    "SELECT COUNT(DISTINCT p.papel)
     FROM participantes p
     INNER JOIN relatos r
        ON r.caso_id = p.caso_id
       AND r.usuario_id = p.usuario_id
     WHERE p.caso_id = ?
       AND p.papel IN ('parte_a', 'parte_b')"
);

$stmt->execute([$casoId]);
$tesesEnviadas = (int) $stmt->fetchColumn();
$ambasTesesEnviadas = ($tesesEnviadas === 2);

/*
|--------------------------------------------------------------------------
| BUSCA PROPOSTA ATIVA
|--------------------------------------------------------------------------
*/

$stmt = db()->prepare(
    "SELECT
        a.*,
        u.nome AS proponente
     FROM acordos a
     INNER JOIN usuarios u
        ON u.id = a.proposto_por
     WHERE a.caso_id = ?
       AND a.status = 'pendente'
     ORDER BY a.id DESC
     LIMIT 1"
);

$stmt->execute([$casoId]);
$acordo = $stmt->fetch();

/*
|--------------------------------------------------------------------------
| BUSCA HISTÓRICO DE PROPOSTAS
|--------------------------------------------------------------------------
*/

$stmt = db()->prepare(
    "SELECT
        a.*,
        u.nome AS proponente,
        ur.nome AS nome_recusador
     FROM acordos a
     INNER JOIN usuarios u
        ON u.id = a.proposto_por
     LEFT JOIN usuarios ur
        ON ur.id = a.recusado_por
     WHERE a.caso_id = ?
     ORDER BY a.id DESC"
);

$stmt->execute([$casoId]);
$historicoAcordos = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| IDENTIFICA PAPEL DO USUÁRIO
|--------------------------------------------------------------------------
*/

$stmt = db()->prepare(
    "SELECT papel
     FROM participantes
     WHERE caso_id = ?
       AND usuario_id = ?"
);

$stmt->execute([
    $casoId,
    $usuario['id']
]);

$participante = $stmt->fetch();
$meuPapel = $participante['papel'] ?? null;

/*
|--------------------------------------------------------------------------
| VERIFICA ACEITE DO USUÁRIO
|--------------------------------------------------------------------------
*/

$meuAceite = false;

if ($acordo) {

    if ($meuPapel === 'parte_a') {
        $meuAceite = (bool) $acordo['aceite_a'];
    } elseif ($meuPapel === 'parte_b') {
        $meuAceite = (bool) $acordo['aceite_b'];
    }
}

/*
|--------------------------------------------------------------------------
| MEDIAÇÃO
|--------------------------------------------------------------------------
*/

$mediacao = null;

if ($ambasTesesEnviadas) {
    $mediacao = montarMediacao($relatos);
}

?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width,initial-scale=1">
    <title>Mediação - Via Pacífica</title>
    <link rel="stylesheet" href="public/style.css">
</head>

<body>

<header class="topo">
    <strong>Via Pacífica</strong>

    <nav>
        <a href="caso.php?id=<?= (int)$casoId ?>">
            Caso
        </a>

        <a href="dashboard.php">
            Painel
        </a>

        <a href="logout.php">
            Sair
        </a>
    </nav>
</header>

<main class="container">

    <p>
        <a href="caso.php?id=<?= (int)$casoId ?>">
            ← Voltar para o caso
        </a>
    </p>

    <h1>
        Mediação:
        <?= escapar($caso['titulo']) ?>
    </h1>

    <div class="status-box">
        <strong>Status:</strong>
        <?= escapar($caso['status']) ?>
    </div>

    <?php if ($erro): ?>
        <div class="erro">
            <?= escapar($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($mensagem): ?>
        <div class="sucesso">
            <?= escapar($mensagem) ?>
        </div>
    <?php endif; ?>

    <!--
    --------------------------------------------------------------------------
    | CONFIRMAÇÃO DAS DUAS TESES
    --------------------------------------------------------------------------
    -->

    <section class="card">
        <h2>Visão das duas partes</h2>

        <?php if ($ambasTesesEnviadas): ?>

            <p class="sucesso">
                ✓ Parte A e Parte B já apresentaram suas teses.
                A negociação pode avançar para propostas de acordo.
            </p>

        <?php else: ?>

            <p>
                Antes de iniciar a negociação, é necessário que as duas
                partes apresentem suas próprias versões do conflito.
            </p>

            <p class="ajuda">
                <?= $tesesEnviadas ?> de 2 partes já enviaram sua tese.
            </p>

        <?php endif; ?>
    </section>

    <?php if ($mediacao): ?>

        <section class="card destaque">
            <h2>Objetivo da mediação</h2>

            <p>
                <?= escapar($mediacao['objetivo']) ?>
            </p>
        </section>

        <section class="grid">

            <?php foreach ($mediacao['pontos'] as $ponto): ?>

                <article class="card">
                    <h2>
                        <?= escapar($ponto['lado']) ?>
                    </h2>

                    <h3>Observações</h3>
                    <p>
                        <?= nl2br(escapar($ponto['observacoes'])) ?>
                    </p>

                    <h3>Sentimentos</h3>
                    <p>
                        <?= nl2br(escapar($ponto['sentimentos'])) ?>
                    </p>

                    <h3>Necessidades</h3>
                    <p>
                        <?= nl2br(escapar($ponto['necessidades'])) ?>
                    </p>

                    <h3>Pedido</h3>
                    <p>
                        <?= nl2br(escapar($ponto['pedido'])) ?>
                    </p>
                </article>

            <?php endforeach; ?>

        </section>

        <section class="card">
            <h2>Perguntas para o diálogo</h2>

            <ol>
                <?php foreach ($mediacao['perguntas'] as $pergunta): ?>
                    <li><?= escapar($pergunta) ?></li>
                <?php endforeach; ?>
            </ol>
        </section>

    <?php endif; ?>

    <!--
    --------------------------------------------------------------------------
    | PROPOSTA DE ACORDO
    --------------------------------------------------------------------------
    -->

    <section class="card">
        <h2>Proposta de acordo</h2>

        <?php if (!$ambasTesesEnviadas): ?>

            <p>
                A criação de propostas está bloqueada até que Parte A e
                Parte B enviem suas teses.
            </p>

        <?php elseif ($caso['status'] === 'resolvido' || $caso['status'] === 'encerrado'): ?>

            <p>
                Este conflito já foi resolvido ou encerrado.
            </p>

        <?php elseif (!$acordo): ?>

            <p>
                Não existe uma proposta aguardando resposta.
                Como uma proposta recusada permanece no histórico,
                qualquer uma das partes pode formular uma nova proposta.
            </p>

            <form method="post">
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= escapar(csrfToken()) ?>">

                <input
                    type="hidden"
                    name="acao"
                    value="propor_acordo">

                <label>
                    Nova proposta
                    <textarea
                        name="texto_acordo"
                        maxlength="5000"
                        required
                        placeholder="Ex.: As partes concordam em..."></textarea>
                </label>

                <button class="botao">
                    Enviar nova proposta
                </button>
            </form>

        <?php else: ?>

            <div class="acordo">

                <h3>
                    Proposta atual
                </h3>

                <p>
                    <?= nl2br(escapar($acordo['texto'])) ?>
                </p>

                <p class="ajuda">
                    Proposto por:
                    <strong>
                        <?= escapar($acordo['proponente']) ?>
                    </strong>
                </p>

                <div class="aceites">

                    <div class="aceite">
                        <strong>Parte A</strong>

                        <?php if ($acordo['aceite_a']): ?>
                            <span class="aceito">
                                ✓ Aceitou
                            </span>
                        <?php else: ?>
                            <span class="pendente">
                                Aguardando resposta
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="aceite">
                        <strong>Parte B</strong>

                        <?php if ($acordo['aceite_b']): ?>
                            <span class="aceito">
                                ✓ Aceitou
                            </span>
                        <?php else: ?>
                            <span class="pendente">
                                Aguardando resposta
                            </span>
                        <?php endif; ?>
                    </div>

                </div>

                <?php if (!$meuAceite): ?>

                    <div class="grid">

                        <form method="post">
                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= escapar(csrfToken()) ?>">

                            <input
                                type="hidden"
                                name="acao"
                                value="aceitar_acordo">

                            <button class="botao">
                                Aceitar proposta
                            </button>
                        </form>

                        <form method="post">
                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= escapar(csrfToken()) ?>">

                            <input
                                type="hidden"
                                name="acao"
                                value="recusar_acordo">

                            <label>
                                Motivo da recusa (opcional)
                                <textarea
                                    name="motivo_recusa"
                                    maxlength="2000"
                                    placeholder="Explique o que precisa ser reformulado..."></textarea>
                            </label>

                            <button class="botao" type="submit">
                                Recusar e solicitar nova proposta
                            </button>
                        </form>

                    </div>

                <?php else: ?>

                    <div class="sucesso">
                        Você já aceitou esta proposta.
                        Aguardando a outra parte.
                    </div>

                <?php endif; ?>

            </div>

        <?php endif; ?>
    </section>

    <!--
    --------------------------------------------------------------------------
    | HISTÓRICO DAS PROPOSTAS
    --------------------------------------------------------------------------
    -->

    <?php if (!empty($historicoAcordos)): ?>

        <section class="card">
            <h2>Histórico da negociação</h2>

            <?php foreach ($historicoAcordos as $item): ?>

                <article class="acordo">

                    <h3>
                        Proposta #<?= (int)$item['id'] ?>
                    </h3>

                    <p>
                        <?= nl2br(escapar($item['texto'])) ?>
                    </p>

                    <p class="ajuda">
                        Proposta por:
                        <strong>
                            <?= escapar($item['proponente']) ?>
                        </strong>
                    </p>

                    <?php if ($item['status'] === 'recusado'): ?>

                        <p class="erro">
                            Proposta recusada
                            <?php if (!empty($item['nome_recusador'])): ?>
                                por <?= escapar($item['nome_recusador']) ?>.
                            <?php endif; ?>
                        </p>

                        <?php if (!empty($item['motivo_recusa'])): ?>
                            <p>
                                <strong>Motivo da recusa:</strong><br>
                                <?= nl2br(escapar($item['motivo_recusa'])) ?>
                            </p>
                        <?php endif; ?>

                    <?php elseif ($item['status'] === 'aceito'): ?>

                        <p class="sucesso">
                            ✓ Aceita pelas duas partes.
                        </p>

                    <?php elseif ($item['status'] === 'pendente'): ?>

                        <p class="pendente">
                            Proposta atualmente em análise.
                        </p>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

    <!--
    --------------------------------------------------------------------------
    | ENCERRAMENTO
    --------------------------------------------------------------------------
    -->

    <?php if ($caso['status'] === 'resolvido'): ?>

        <section class="card destaque">
            <h2>Acordo aceito pelas duas partes</h2>

            <p>
                As duas partes aceitaram a mesma proposta.
                O conflito está pronto para encerramento.
            </p>

            <form method="post">
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= escapar(csrfToken()) ?>">

                <input
                    type="hidden"
                    name="acao"
                    value="encerrar">

                <button class="botao">
                    Encerrar conflito
                </button>
            </form>
        </section>

    <?php elseif ($caso['status'] === 'encerrado'): ?>

        <section class="card destaque">
            <h2>Conflito encerrado</h2>

            <p>
                Este conflito foi encerrado depois do aceite das duas partes.
            </p>

            <?php if (!empty($caso['encerrado_em'])): ?>
                <p class="ajuda">
                    Encerrado em:
                    <?= escapar(
                        date(
                            'd/m/Y H:i',
                            strtotime($caso['encerrado_em'])
                        )
                    ) ?>
                </p>
            <?php endif; ?>
        </section>

    <?php endif; ?>

</main>

</body>
</html>
