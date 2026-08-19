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
| PROCESSAMENTO DAS AÇÕES
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    validarCsrf();

    $acao = $_POST['acao'] ?? '';


    /*
    |--------------------------------------------------------------------------
    | CRIAR PROPOSTA DE ACORDO
    |--------------------------------------------------------------------------
    */

    if ($acao === 'propor_acordo') {

        if (
            $caso['status'] === 'resolvido' ||
            $caso['status'] === 'encerrado'
        ) {

            $erro = 'Este conflito já foi resolvido ou encerrado.';
        } else {

            $textoAcordo = trim(
                $_POST['texto_acordo'] ?? ''
            );

            if ($textoAcordo === '') {

                $erro = 'Escreva uma proposta de acordo.';
            } else {

                db()->beginTransaction();

                try {

                    /*
                    | Apenas uma proposta ativa neste MVP.
                    | Caso seja criada uma nova proposta,
                    | a anterior é substituída.
                    */

                    $stmt = db()->prepare(
                        "DELETE FROM acordos
                         WHERE caso_id = ?"
                    );

                    $stmt->execute([
                        $casoId
                    ]);


                    /*
                    | Cria a nova proposta
                    */

                    $stmt = db()->prepare(
                        "INSERT INTO acordos
                        (
                            caso_id,
                            proposto_por,
                            texto
                        )
                        VALUES (?, ?, ?)"
                    );

                    $stmt->execute([
                        $casoId,
                        $usuario['id'],
                        $textoAcordo
                    ]);


                    /*
                    | Atualiza o status do conflito
                    */

                    $stmt = db()->prepare(
                        "UPDATE casos
                         SET status = 'acordo_proposto'
                         WHERE id = ?"
                    );

                    $stmt->execute([
                        $casoId
                    ]);


                    db()->commit();

                    $mensagem =
                        'Proposta de acordo criada com sucesso.';
                } catch (Throwable $e) {

                    db()->rollBack();

                    $erro =
                        'Não foi possível criar a proposta de acordo.';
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

        if ($caso['status'] !== 'acordo_proposto') {

            $erro =
                'Não existe uma proposta aguardando aceite.';
        } else {

            /*
            | Busca a proposta atual
            */

            $stmt = db()->prepare(
                "SELECT *
                 FROM acordos
                 WHERE caso_id = ?
                 ORDER BY id DESC
                 LIMIT 1"
            );

            $stmt->execute([
                $casoId
            ]);

            $acordo = $stmt->fetch();


            if (!$acordo) {

                $erro =
                    'Proposta de acordo não encontrada.';
            } else {

                /*
                | Descobre se o usuário é Parte A ou Parte B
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


                if (!$participante) {

                    $erro =
                        'Você não participa deste caso.';
                } else {

                    /*
                    | Registra o aceite da parte correspondente
                    */

                    if ($participante['papel'] === 'parte_a') {

                        $stmt = db()->prepare(
                            "UPDATE acordos
                             SET
                                aceite_a = TRUE,
                                aceito_a_em = CURRENT_TIMESTAMP
                             WHERE id = ?"
                        );
                    } else {

                        $stmt = db()->prepare(
                            "UPDATE acordos
                             SET
                                aceite_b = TRUE,
                                aceito_b_em = CURRENT_TIMESTAMP
                             WHERE id = ?"
                        );
                    }

                    $stmt->execute([
                        $acordo['id']
                    ]);


                    /*
                    | Verifica os dois aceites
                    */

                    $stmt = db()->prepare(
                        "SELECT
                            aceite_a,
                            aceite_b
                         FROM acordos
                         WHERE id = ?"
                    );

                    $stmt->execute([
                        $acordo['id']
                    ]);

                    $estado = $stmt->fetch();


                    /*
                    | Se A e B aceitaram:
                    | acordo = resolvido
                    */

                    if (
                        $estado &&
                        $estado['aceite_a'] &&
                        $estado['aceite_b']
                    ) {

                        $stmt = db()->prepare(
                            "UPDATE casos
                             SET status = 'resolvido'
                             WHERE id = ?"
                        );

                        $stmt->execute([
                            $casoId
                        ]);

                        $mensagem =
                            'As duas partes aceitaram o acordo. '
                            . 'O conflito foi resolvido.';
                    } else {

                        $mensagem =
                            'Seu aceite foi registrado. '
                            . 'Agora aguardamos a outra parte.';
                    }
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

        /*
        | Busca o acordo
        */

        $stmt = db()->prepare(
            "SELECT *
             FROM acordos
             WHERE caso_id = ?
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute([
            $casoId
        ]);

        $acordo = $stmt->fetch();


        if (!$acordo) {

            $erro =
                'Não existe acordo neste conflito.';
        } elseif (
            !$acordo['aceite_a'] ||
            !$acordo['aceite_b']
        ) {

            $erro =
                'O conflito só pode ser encerrado '
                . 'depois que as duas partes aceitarem o acordo.';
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

            $stmt->execute([
                $casoId
            ]);

            $mensagem =
                'Conflito encerrado com sucesso.';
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
| BUSCA RELATOS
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

$stmt->execute([
    $casoId
]);

$relatos = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| BUSCA ACORDO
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

     ORDER BY a.id DESC

     LIMIT 1"
);

$stmt->execute([
    $casoId
]);

$acordo = $stmt->fetch();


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

        $meuAceite =
            (bool) $acordo['aceite_a'];
    } elseif ($meuPapel === 'parte_b') {

        $meuAceite =
            (bool) $acordo['aceite_b'];
    }
}


/*
|--------------------------------------------------------------------------
| MEDIAÇÃO
|--------------------------------------------------------------------------
*/

$mediacao = null;

if (count($relatos) >= 2) {

    $mediacao =
        montarMediacao($relatos);
}

?>

<!doctype html>

<html lang="pt-BR">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width,initial-scale=1">

    <title>
        Mediação - Via Pacífica
    </title>

    <link
        rel="stylesheet"
        href="public/style.css">

</head>


<body>


    <header class="topo">

        <strong>
            Via Pacífica
        </strong>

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

            <strong>
                Status:
            </strong>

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


        <?php if ($mediacao): ?>


            <section class="card destaque">

                <h2>
                    Objetivo da mediação
                </h2>

                <p>

                    <?= escapar(
                        $mediacao['objetivo']
                    ) ?>

                </p>

            </section>


            <section class="grid">


                <?php foreach (
                    $mediacao['pontos']
                    as $ponto
                ): ?>


                    <article class="card">

                        <h2>
                            <?= escapar(
                                $ponto['lado']
                            ) ?>
                        </h2>


                        <h3>
                            Observações
                        </h3>

                        <p>

                            <?= nl2br(
                                escapar(
                                    $ponto['observacoes']
                                )
                            ) ?>

                        </p>


                        <h3>
                            Sentimentos
                        </h3>

                        <p>

                            <?= nl2br(
                                escapar(
                                    $ponto['sentimentos']
                                )
                            ) ?>

                        </p>


                        <h3>
                            Necessidades
                        </h3>

                        <p>

                            <?= nl2br(
                                escapar(
                                    $ponto['necessidades']
                                )
                            ) ?>

                        </p>


                        <h3>
                            Pedido
                        </h3>

                        <p>

                            <?= nl2br(
                                escapar(
                                    $ponto['pedido']
                                )
                            ) ?>

                        </p>

                    </article>


                <?php endforeach; ?>


            </section>


            <section class="card">

                <h2>
                    Perguntas para o diálogo
                </h2>


                <ol>

                    <?php foreach (
                        $mediacao['perguntas']
                        as $pergunta
                    ): ?>

                        <li>

                            <?= escapar(
                                $pergunta
                            ) ?>

                        </li>

                    <?php endforeach; ?>

                </ol>

            </section>


            <!--
|--------------------------------------------------------------------------
| PROPOSTA DE ACORDO
|--------------------------------------------------------------------------
-->

            <section class="card">

                <h2>
                    Proposta de acordo
                </h2>


                <?php if (!$acordo): ?>


                    <?php if (
                        $caso['status'] !== 'encerrado'
                    ): ?>


                        <p>

                            Depois de compreender as duas versões,
                            uma das partes pode formular uma proposta
                            de acordo.

                        </p>


                        <form method="post">


                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= escapar(
                                            csrfToken()
                                        ) ?>">


                            <input
                                type="hidden"
                                name="acao"
                                value="propor_acordo">


                            <label>

                                Proposta

                                <textarea
                                    name="texto_acordo"
                                    maxlength="5000"
                                    required
                                    placeholder="Ex.: As partes concordam em..."></textarea>

                            </label>


                            <button class="botao">

                                Propor acordo

                            </button>


                        </form>


                    <?php endif; ?>


                <?php else: ?>


                    <div class="acordo">

                        <h3>
                            Acordo proposto
                        </h3>


                        <p>

                            <?= nl2br(
                                escapar(
                                    $acordo['texto']
                                )
                            ) ?>

                        </p>


                        <p class="ajuda">

                            Proposto por:
                            <strong>

                                <?= escapar(
                                    $acordo['proponente']
                                ) ?>

                            </strong>

                        </p>


                        <div class="aceites">


                            <div class="aceite">

                                <strong>
                                    Parte A
                                </strong>

                                <?php if (
                                    $acordo['aceite_a']
                                ): ?>

                                    <span class="aceito">
                                        ✓ Aceitou
                                    </span>

                                <?php else: ?>

                                    <span class="pendente">
                                        Aguardando aceite
                                    </span>

                                <?php endif; ?>

                            </div>


                            <div class="aceite">

                                <strong>
                                    Parte B
                                </strong>

                                <?php if (
                                    $acordo['aceite_b']
                                ): ?>

                                    <span class="aceito">
                                        ✓ Aceitou
                                    </span>

                                <?php else: ?>

                                    <span class="pendente">
                                        Aguardando aceite
                                    </span>

                                <?php endif; ?>

                            </div>


                        </div>


                        <?php if (
                            $caso['status'] === 'acordo_proposto'
                            && !$meuAceite
                        ): ?>


                            <form method="post">

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= escapar(
                                                csrfToken()
                                            ) ?>">


                                <input
                                    type="hidden"
                                    name="acao"
                                    value="aceitar_acordo">


                                <button class="botao">

                                    Aceitar acordo

                                </button>

                            </form>


                        <?php elseif ($meuAceite): ?>


                            <div class="sucesso">

                                Você já aceitou este acordo.

                            </div>


                        <?php endif; ?>


                    <?php endif; ?>


            </section>


            <!--
|--------------------------------------------------------------------------
| ENCERRAMENTO
|--------------------------------------------------------------------------
-->

            <?php if (
                $caso['status'] === 'resolvido'
            ): ?>


                <section class="card destaque">

                    <h2>
                        Acordo aceito pelas duas partes
                    </h2>


                    <p>

                        As duas partes aceitaram a proposta.
                        O conflito está resolvido.

                    </p>


                    <form method="post">

                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= escapar(
                                        csrfToken()
                                    ) ?>">


                        <input
                            type="hidden"
                            name="acao"
                            value="encerrar">


                        <button class="botao">

                            Encerrar conflito

                        </button>

                    </form>


                </section>


            <?php elseif (
                $caso['status'] === 'encerrado'
            ): ?>


                <section class="card destaque">

                    <h2>
                        Conflito encerrado
                    </h2>


                    <p>

                        Este conflito foi encerrado depois
                        do aceite das duas partes.

                    </p>


                    <?php if (
                        !empty($caso['encerrado_em'])
                    ): ?>

                        <p class="ajuda">

                            Encerrado em:

                            <?= escapar(
                                date(
                                    'd/m/Y H:i',
                                    strtotime(
                                        $caso['encerrado_em']
                                    )
                                )
                            ) ?>

                        </p>

                    <?php endif; ?>


                </section>


            <?php endif; ?>


        <?php endif; ?>


    </main>

</body>

</html>