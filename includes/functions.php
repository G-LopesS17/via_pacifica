<?php
declare(strict_types=1);

function gerarCodigoCaso(): string
{
    return strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
}

function buscarCasoDoUsuario(int $casoId, int $usuarioId): ?array
{
    $sql = "SELECT c.*
            FROM casos c
            INNER JOIN participantes p ON p.caso_id = c.id
            WHERE c.id = ? AND p.usuario_id = ?";
    $stmt = db()->prepare($sql);
    $stmt->execute([$casoId, $usuarioId]);
    return $stmt->fetch() ?: null;
}

function montarMediacao(array $relatos): array
{
    $resultado = [
        'objetivo' => 'Encontrar uma solução segura e mutuamente aceitável, sem transformar o diálogo em disputa sobre quem é a pessoa “certa” ou “errada”.',
        'pontos' => [],
        'perguntas' => [
            'O que cada pessoa observou diretamente, sem interpretações ou julgamentos?',
            'Que impacto a situação teve em cada participante?',
            'Qual necessidade importante de cada lado parece estar por trás do conflito?',
            'Qual pedido concreto poderia reduzir a tensão e prevenir uma repetição do problema?'
        ],
        'modelo' => 'Quando ocorreu [fato observável], eu me senti [sentimento], porque para mim é importante [necessidade]. Você estaria disposto(a) a [pedido concreto e possível]?'
    ];

    foreach ($relatos as $i => $relato) {
        $lado = $i === 0 ? 'Parte A' : 'Parte B';

        $resultado['pontos'][] = [
            'lado' => $lado,
            'observacoes' => $relato['observacoes'] ?: 'Não informado.',
            'sentimentos' => $relato['sentimentos'] ?: 'Não informado.',
            'necessidades' => $relato['necessidades'] ?: 'Não informado.',
            'pedido' => $relato['pedido'] ?: 'Não informado.'
        ];
    }

    return $resultado;
}
