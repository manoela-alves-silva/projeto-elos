<?php

declare(strict_types=1);

/*
 * INÍCIO — a professora entende a situação sem abrir nenhuma aba.
 *
 * Com cara de galeria: no topo, a parede "Em cartaz", com cada
 * exposição em andamento como um quadro com a etiqueta de museu.
 * Embaixo, a exposição em acompanhamento (a que está em cartaz ou a
 * próxima), com as próximas atividades, pendências e concluídas. Na
 * lateral, os alertas e os próximos eventos dos outros projetos da
 * galeria (Cine Clube, Café Cultural...). Tudo vem do que foi
 * cadastrado; o que não existe não aparece.
 */

use Elos\Frontend\Fases;
use Elos\Frontend\Identidade;
use Elos\Frontend\MenuLateral;
use Elos\Frontend\Planejamento;
use Elos\Frontend\Projetos;

use function Elos\Frontend\apiLista;
use function Elos\Frontend\slugDaExposicao;
use function Elos\Frontend\idDaExposicaoNoParametro;
use function Elos\Frontend\linkExposicao;
use function Elos\Frontend\classeStatusEvento;
use function Elos\Frontend\dataHoraBr;
use function Elos\Frontend\diasAte;
use function Elos\Frontend\diaMes;
use function Elos\Frontend\esc;
use function Elos\Frontend\exposicaoAtiva;
use function Elos\Frontend\flash;
use function Elos\Frontend\hoje;
use function Elos\Frontend\intervaloBr;
use function Elos\Frontend\mesAbreviado;
use function Elos\Frontend\rotuloStatusEvento;
use function Elos\Frontend\preCarregar;
use function Elos\Frontend\usuarioLogado;

require_once __DIR__ . '/src/Planejamento.php';
require_once __DIR__ . '/src/Identidade.php';

preCarregar(['/api/eventos', '/api/fichas']);
$usuario = usuarioLogado('entrar');

$todosEventos = apiLista('/api/eventos', 'eventos');
$apiIndisponivel = $todosEventos === null;

// Todos os eventos ativos de uma vez (um pedido só); depois separa as
// exposições (o foco do Início) dos eventos dos outros projetos.
$planosTodos = Planejamento::carregarVarios(
    array_values(array_filter($todosEventos ?? [], 'Elos\Frontend\exposicaoAtiva'))
);
$planos = array_values(array_filter(
    $planosTodos,
    static fn(Planejamento $p): bool => Projetos::doEvento($p->evento) === Projetos::EXPOSICOES
));

// Ficha dos eventos de projeto (para mostrar o filme, a obra...).
$fichas = [];
foreach (apiLista('/api/fichas', 'fichas') ?? [] as $ficha) {
    $fichas[(int) $ficha['evento_id']] = is_array($ficha['dados'] ?? null) ? $ficha['dados'] : [];
}

// Em cartaz hoje primeiro; depois as próximas a começar; sem data no fim.
$hoje = hoje();
$ordem = static function (Planejamento $p) use ($hoje): array {
    ['inicio' => $inicio, 'fim' => $fim] = $p->periodo();
    $emCartaz = $inicio !== null && $inicio <= $hoje && ($fim === null || $fim >= $hoje);

    return [$emCartaz ? 0 : ($inicio !== null && $inicio > $hoje ? 1 : 2), $inicio ?? '9999-12-31'];
};
usort($planos, static fn(Planejamento $a, Planejamento $b): int => $ordem($a) <=> $ordem($b));

$escolhida = idDaExposicaoNoParametro($_GET['exposicao'] ?? '');
$foco = null;
foreach ($planos as $plano) {
    if ($plano->id() === $escolhida) {
        $foco = $plano;
    }
}
$foco ??= $planos[0] ?? null;

// Links do planejamento já são endereços completos (/exposicao/nome#...).
$linkPagina = static fn(string $link): string => $link;

// O que precisa de atenção em todos os eventos da galeria.
$alertas = [];
$minhas = [];
foreach ($planosTodos as $plano) {
    foreach ($plano->alertas() as $alerta) {
        $alertas[] = $alerta + ['_plano' => $plano];
    }

    foreach ($plano->necessidades ?? [] as $tarefa) {
        if (
            (int) ($tarefa['usuario_responsavel_id'] ?? 0) === $usuario['id']
            && !in_array(Planejamento::estadoNecessidade($tarefa), ['concluido', 'cancelado'], true)
        ) {
            $minhas[] = $tarefa + ['_plano' => $plano];
        }
    }
}
usort($alertas, static fn(array $a, array $b): int => ($a['prazo'] ?? '') <=> ($b['prazo'] ?? ''));
usort($minhas, static fn(array $a, array $b): int => ($a['prazo'] ?? '9999-12-31') <=> ($b['prazo'] ?? '9999-12-31'));

// Números de todos os eventos em andamento (exposições e projetos).
$painel = ['atrasadas' => 0, 'semana' => 0];
foreach ($planosTodos as $plano) {
    $painel['atrasadas'] += $plano->resumo()['atrasadas'];
    foreach ($plano->necessidades ?? [] as $tarefa) {
        if (Planejamento::estadoNecessidade($tarefa) === 'pendente' && !empty($tarefa['prazo']) && diasAte((string) $tarefa['prazo']) <= 7) {
            $painel['semana']++;
        }
    }
}

// Saudação útil: quantos itens estão atrasados e quantos vencem hoje,
// em todos os projetos da galeria.
$agora = ['atrasados' => 0, 'hoje' => 0];
foreach ($planosTodos as $plano) {
    foreach ($plano->necessidades ?? [] as $tarefa) {
        $estado = Planejamento::estadoNecessidade($tarefa);
        if ($estado === 'atrasado') {
            $agora['atrasados']++;
        } elseif ($estado === 'pendente' && (string) ($tarefa['prazo'] ?? '') === $hoje) {
            $agora['hoje']++;
        }
    }
}
$plural = static fn(int $n, string $um, string $varios): string => $n . ' ' . ($n === 1 ? $um : $varios);
$resumoDoDia = match (true) {
    $agora['atrasados'] === 0 && $agora['hoje'] === 0 => 'Nada atrasado e nada vencendo hoje.',
    $agora['hoje'] === 0 => $plural($agora['atrasados'], 'item atrasado', 'itens atrasados') . '.',
    $agora['atrasados'] === 0 => $plural($agora['hoje'], 'item vence', 'itens vencem') . ' hoje.',
    default => $plural($agora['atrasados'], 'item atrasado', 'itens atrasados') . ' e ' . $agora['hoje'] . ' para hoje.',
};

// Também na galeria: os próximos eventos dos outros projetos (de hoje
// em diante, os sem data no fim).
$tambem = array_values(array_filter(
    $planosTodos,
    static fn(Planejamento $p): bool => Projetos::doEvento($p->evento) !== Projetos::EXPOSICOES
        && (($p->agenda['abertura'] ?? '') === '' || (string) $p->agenda['abertura'] >= $hoje)
));
usort($tambem, static fn(Planejamento $a, Planejamento $b): int =>
    (($a->agenda['abertura'] ?? '') ?: '9999') . ($a->agenda['horario'] ?? '')
    <=> (($b->agenda['abertura'] ?? '') ?: '9999') . ($b->agenda['horario'] ?? ''));

/** Projeto, nome a mostrar e cor de um evento (para a lateral e os alertas). */
$infoDoEvento = static function (Planejamento $plano) use ($fichas): array {
    $projeto = Projetos::dados(Projetos::doEvento($plano->evento));

    return [
        'projeto' => $projeto,
        'nome' => Projetos::tituloDoEvento($projeto, $fichas[$plano->id()] ?? null, $plano->titulo()),
        'cor' => Identidade::corDoTipo($plano->evento['tipo_evento_nome'] ?? null, $plano->evento['tipo_evento_cor'] ?? null),
    ];
};

// Busca (?q=): em todos os eventos da galeria, inclusive os encerrados.
$buscando = is_string($_GET['q'] ?? null);
$busca = $buscando ? trim($_GET['q']) : '';
$encontrados = [];
if ($busca !== '') {
    foreach ($todosEventos ?? [] as $evento) {
        $projeto = Projetos::dados(Projetos::doEvento($evento));
        $nome = Projetos::tituloDoEvento($projeto, $fichas[(int) $evento['id']] ?? null, (string) ($evento['titulo'] ?? ''));
        $texto = implode(' ', [$nome, $evento['titulo'] ?? '', $projeto['nome'], $evento['local_nome'] ?? '', $evento['responsavel_nome'] ?? '']);

        if (mb_stripos($texto, $busca) !== false) {
            $encontrados[] = ['evento' => $evento, 'nome' => $nome, 'projeto' => $projeto['nome']];
        }
    }
}

if ($foco !== null) {
    $resumo = $foco->resumo();
    $fasesFoco = Fases::agrupar($foco->necessidades ?? []);
    $etapasNoGrafico = array_values(array_intersect(array_keys(Fases::ROTULOS_ETAPA), array_column($fasesFoco, 'etapa')));
    $periodo = $foco->periodo();
    $proximas = $foco->proximasAtividades(8);
    $proximoMarco = null;
    foreach ($foco->itensDatados() as $item) {
        if ($item['origem'] === 'marco' && $item['data'] >= $hoje) {
            $proximoMarco = $item;
            break;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Início | ELOS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/base.css?v=2026-12-22">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=2026-11-01">
    <link rel="stylesheet" href="assets/css/planejamento.css?v=2026-10-29">
    <link rel="stylesheet" href="assets/css/inicio.css?v=2026-12-22">
    <!-- Ícone do ELOS na aba do navegador, no celular e no app instalado. -->
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="assets/img/icone-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="assets/img/icone-180.png">
    <link rel="manifest" href="assets/elos.webmanifest">
    <meta name="theme-color" content="#123d59">
</head>
<body>

<div class="app-shell">

    <?php MenuLateral::renderizar('inicio', true, $usuario['nome'], $usuario['primeiroNome'], $usuario['perfil']); ?>

    <main class="main-content">

        <header class="topbar">
            <form class="topbar-search<?= $buscando ? ' busca-aberta' : '' ?>" action="./" method="get" role="search">
                <span class="search-icon">⌕</span>
                <input type="search" name="q" placeholder="Buscar evento…" aria-label="Buscar evento" value="<?= esc($busca) ?>">
            </form>

            <div class="topbar-actions">
                <?php if ($alertas !== []): ?>
                    <a href="#alertas" class="icon-button" aria-label="<?= count($alertas) ?> alerta(s)" title="<?= count($alertas) ?> alerta(s)">
                        ♢ <span class="notification-dot"></span>
                    </a>
                <?php endif; ?>
                <div class="topbar-user">
                    <div class="user-avatar small"><?= esc(mb_strtoupper(mb_substr($usuario['nome'], 0, 1))) ?></div>
                    <div>
                        <strong><?= esc($usuario['primeiroNome']) ?></strong>
                        <span><?= esc($usuario['perfil']) ?></span>
                    </div>
                </div>
            </div>
        </header>

        <div class="content-wrapper">

            <?php if (($avisoInicio = flash('inicio')) !== ''): ?>
                <div class="aviso aviso-ok" role="status"><?= esc($avisoInicio) ?></div>
            <?php endif; ?>

            <?php if ($apiIndisponivel): ?>
                <div class="aviso aviso-erro" role="alert">Não foi possível falar com o servidor do ELOS. Recarregue a página em instantes.</div>
            <?php endif; ?>

            <?php if ($busca !== ''): ?>
                <article class="panel busca-resultado" aria-label="Resultado da busca">
                    <div class="panel-header">
                        <h2>Busca por “<?= esc($busca) ?>”</h2>
                        <a href="./" class="text-link">Limpar</a>
                    </div>
                    <?php if ($encontrados === []): ?>
                        <p class="lateral-vazio">Nenhum evento encontrado.</p>
                    <?php else: ?>
                        <ul class="lista-minhas">
                            <?php foreach ($encontrados as $achado): ?>
                                <li>
                                    <a href="<?= esc(linkExposicao((int) $achado['evento']['id'])) ?>">
                                        <strong><?= esc($achado['nome']) ?></strong>
                                        <span><?= esc($achado['projeto']) ?> · <?= esc(rotuloStatusEvento((string) ($achado['evento']['status'] ?? ''))) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>
            <?php endif; ?>

            <section class="welcome-section">
                <div>
                    <p class="eyebrow">Galeria de Arte La Salle</p>
                    <h1>Olá, <?= esc($usuario['primeiroNome']) ?>.</h1>
                    <p class="resumo-do-dia"><?= esc($planosTodos !== [] ? $resumoDoDia : 'Vamos dar movimento à galeria.') ?></p>
                </div>
                <div class="acoes-cabecalho">
                    <?php if ($usuario['podeGerenciar']): ?>
                        <details class="novo-evento">
                            <summary class="primary-button"><span>+</span> Novo evento</summary>
                            <ul>
                                <li><a href="nova-exposicao">Exposição</a></li>
                                <?php foreach (Projetos::comArea() as $chave): ?>
                                    <?php $projetoNovo = Projetos::dados($chave); ?>
                                    <li><a href="<?= esc($projetoNovo['lista'] . '/' . $projetoNovo['rota_nova']) ?>"><?= esc($projetoNovo['nome']) ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($planosTodos === []): ?>

                <article class="panel">
                    <div class="empty-state large">
                        <div class="empty-icon">▣</div>
                        <h2>Nenhum evento em andamento</h2>
                        <p>Crie um evento e diga o que ele precisa. O ELOS organiza as datas, o calendário e as pendências.</p>
                    </div>
                </article>

            <?php else: ?>

                <!-- PARA VOCÊ (só no celular): as próximas tarefas da pessoa vêm
                     antes da galeria, para não precisar rolar por todas as capas. -->
                <section class="para-voce" id="para-voce" aria-label="Para você">
                    <?php if ($minhas === []): ?>
                        <p class="para-voce-vazio">Nada com você agora.</p>
                    <?php else: ?>
                        <ul>
                            <?php foreach (array_slice($minhas, 0, 3) as $tarefa): ?>
                                <?php $estado = Planejamento::estadoNecessidade($tarefa); ?>
                                <li class="estado-<?= esc($estado) ?><?= $estado === 'pendente' && (string) ($tarefa['prazo'] ?? '') === $hoje ? ' vence-hoje' : '' ?>">
                                    <a href="<?= esc(linkExposicao($tarefa['_plano']->id(), [], '#item-' . (int) $tarefa['id'])) ?>">
                                        <span class="para-voce-texto">
                                            <strong><?= esc($tarefa['titulo'] ?? '') ?></strong>
                                            <small><?= esc($infoDoEvento($tarefa['_plano'])['nome']) ?></small>
                                        </span>
                                        <span class="para-voce-prazo"><?= esc(match (true) {
                                            empty($tarefa['prazo']) => 'sem data',
                                            $estado === 'atrasado' => 'há ' . $plural(-diasAte((string) $tarefa['prazo']), 'dia', 'dias'),
                                            (string) $tarefa['prazo'] === $hoje => 'hoje',
                                            diasAte((string) $tarefa['prazo']) === 1 => 'amanhã',
                                            default => diaMes((string) $tarefa['prazo']),
                                        }) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (count($minhas) > 3): ?>
                            <a href="#suas-pendencias" class="para-voce-mais">Ver minhas <?= count($minhas) ?> pendências</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

                <!-- A PAREDE: cada exposição como um quadro, com a etiqueta de museu -->
                <?php if ($planos !== []): ?>
                <section class="galeria-parede" aria-label="Exposições em cartaz e em preparação">
                    <p class="galeria-parede-titulo">Em cartaz e em preparação</p>
                    <div class="galeria-quadros">
                        <?php foreach ($planos as $plano): ?>
                            <?php
                            $ativo = $plano->id() === $foco->id();
                            $capa = Identidade::urlCapa($plano->evento, 320);
                            $p = $plano->periodo();
                            ?>
                            <a href="?exposicao=<?= esc(slugDaExposicao($plano->id())) ?>#foco"
                               class="galeria-obra<?= $ativo ? ' em-foco' : '' ?>"
                               style="<?= esc(Identidade::estilo($plano->evento, 320)) ?>"
                               <?= $ativo ? 'aria-current="true"' : '' ?>>
                                <span class="obra-moldura">
                                    <span class="obra-tela<?= $capa !== null ? ' com-imagem' : '' ?>">
                                        <?php if ($capa !== null): ?>
                                            <img src="<?= esc($capa) ?>" alt="" loading="lazy">
                                        <?php endif; ?>
                                    </span>
                                </span>
                                <span class="obra-etiqueta">
                                    <strong><?= esc($plano->titulo()) ?></strong>
                                    <span><?= esc($plano->evento['tipo_evento_nome'] ?? 'Exposição') ?> · <?= esc(intervaloBr($p['inicio'], $p['fim'], 'datas a definir')) ?></span>
                                    <span class="obra-situacao <?= classeStatusEvento((string) ($plano->evento['status'] ?? '')) ?>"><?= esc(rotuloStatusEvento((string) ($plano->evento['status'] ?? ''))) ?></span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <!-- TRÊS NÚMEROS: o que pede ação. Cada um diz de onde vem e
                     leva para a lista. -->
                <section class="painel-numeros tres" aria-label="Resumo">
                    <a href="#alertas" class="painel-numero<?= $painel['atrasadas'] > 0 ? ' alerta' : '' ?>">
                        <svg class="numero-icone" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2.5 20h19L12 3z"/><path d="M12 10v4.5M12 17.5v.01"/></svg>
                        <span class="numero-texto">
                            <span class="painel-rotulo">Atrasadas</span>
                            <small>nos eventos em andamento</small>
                        </span>
                        <strong><?= $painel['atrasadas'] ?></strong>
                    </a>
                    <a href="#suas-pendencias" class="painel-numero">
                        <svg class="numero-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/></svg>
                        <span class="numero-texto">
                            <span class="painel-rotulo">Minhas pendências</span>
                            <small>atribuídas a você</small>
                        </span>
                        <strong><?= count($minhas) ?></strong>
                    </a>
                    <a href="calendario" class="painel-numero">
                        <svg class="numero-icone" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                        <span class="numero-texto">
                            <span class="painel-rotulo">Próximos 7 dias</span>
                            <small>itens com prazo chegando</small>
                        </span>
                        <strong><?= $painel['semana'] ?></strong>
                    </a>
                </section>



                <div class="inicio-grade">

                    <div class="inicio-principal">

                        <?php if ($foco === null): ?>
                            <article class="panel">
                                <div class="empty-state">
                                    <div class="empty-icon">▣</div>
                                    <p>Nenhuma exposição em andamento. Os outros eventos da galeria estão ao lado e no calendário.</p>
                                </div>
                            </article>
                        <?php else: ?>

                        <!-- A EXPOSIÇÃO EM ACOMPANHAMENTO -->
                        <article id="foco" class="foco identidade<?= Identidade::urlCapa($foco->evento) !== null ? ' com-capa' : '' ?>" style="<?= esc(Identidade::estilo($foco->evento, 640)) ?>">
                            <div class="foco-cabecalho">
                                <div>
                                    <p class="eyebrow">
                                        <?= esc($foco->evento['tipo_evento_nome'] ?? 'Exposição') ?>
                                        <span class="status-badge <?= classeStatusEvento((string) ($foco->evento['status'] ?? '')) ?>">
                                            <?= esc(rotuloStatusEvento((string) ($foco->evento['status'] ?? ''))) ?>
                                        </span>
                                    </p>
                                    <h2><a href="<?= esc(linkExposicao($foco->id())) ?>"><?= esc($foco->titulo()) ?></a></h2>
                                    <p class="foco-fatos">
                                        <span>◷ <?= esc(intervaloBr($periodo['inicio'], $periodo['fim'], 'Datas a definir')) ?></span>
                                        <?php if (!empty($foco->evento['local_nome'])): ?>
                                            <span>⌖ <?= esc($foco->evento['local_nome']) ?></span>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <a href="<?= esc(linkExposicao($foco->id())) ?>" class="primary-button">Abrir exposição →</a>
                            </div>

                            <div class="foco-numeros">
                                <?php if ($resumo['total'] > 0): ?>
                                    <a href="<?= esc(linkExposicao($foco->id(), [], '#necessidades')) ?>" class="numero pendentes">
                                        <strong><?= $resumo['pendentes'] ?></strong>
                                        <span>pendência<?= $resumo['pendentes'] === 1 ? '' : 's' ?></span>
                                    </a>
                                    <?php if ($resumo['atrasadas'] > 0): ?>
                                        <a href="<?= esc(linkExposicao($foco->id(), [], '#necessidades')) ?>" class="numero atrasadas">
                                            <strong><?= $resumo['atrasadas'] ?></strong>
                                            <span>atrasada<?= $resumo['atrasadas'] === 1 ? '' : 's' ?></span>
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= esc(linkExposicao($foco->id(), [], '#necessidades')) ?>" class="numero concluidas">
                                        <strong><?= $resumo['concluidas'] ?></strong>
                                        <span>concluída<?= $resumo['concluidas'] === 1 ? '' : 's' ?></span>
                                    </a>
                                <?php else: ?>
                                    <p class="numero-vazio">
                                        Nada no planejamento ainda.
                                        <?php if ($usuario['podeGerenciar']): ?>
                                            <a href="<?= esc(linkExposicao($foco->id(), [], '#necessidades')) ?>" class="text-link">Dizer o que esta exposição precisa →</a>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>

                                <?php if ($proximoMarco !== null): ?>
                                    <a href="<?= esc($linkPagina($proximoMarco['link'])) ?>" class="numero marco grupo-<?= esc($proximoMarco['grupo']) ?>">
                                        <strong><?= esc(diaMes($proximoMarco['data'])) ?></strong>
                                        <span><?= esc($proximoMarco['titulo']) ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <?php if ($resumo['total'] > 0): ?>
                                <div class="foco-progresso">
                                    <div class="progresso"><span style="width: <?= $resumo['percentual'] ?>%"></span></div>
                                    <span><?= $resumo['percentual'] ?>% resolvido</span>
                                </div>
                            <?php endif; ?>
                        </article>

                        <!-- ANDAMENTO POR FASE (gráfico de barras) -->
                        <?php if ($fasesFoco !== []): ?>
                            <article class="panel grafico-fases">
                                <div class="panel-header">
                                    <div>
                                        <p class="eyebrow">Da exposição</p>
                                        <h2>Andamento por fase</h2>
                                    </div>
                                    <ul class="grafico-legenda" aria-label="Cores por etapa">
                                        <?php foreach ($etapasNoGrafico as $etapa): ?>
                                            <li style="<?= Fases::estiloCor($etapa) ?>"><?= esc(Fases::ROTULOS_ETAPA[$etapa]) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                                <ol class="grafico-barras">
                                    <?php foreach ($fasesFoco as $fase): ?>
                                        <?php
                                        $pct = $fase['total'] > 0 ? (int) round($fase['feitas'] * 100 / $fase['total']) : 0;
                                        $dica = $fase['rotulo'] . ': ' . $fase['feitas'] . ' feita' . ($fase['feitas'] === 1 ? '' : 's')
                                            . ', ' . $fase['pendentes'] . ' pendente' . ($fase['pendentes'] === 1 ? '' : 's')
                                            . ($fase['atrasadas'] > 0 ? ' (' . $fase['atrasadas'] . ' atrasada' . ($fase['atrasadas'] === 1 ? '' : 's') . ')' : '');
                                        ?>
                                        <li style="<?= Fases::estiloCor($fase['etapa']) ?>">
                                            <a href="<?= esc(linkExposicao($foco->id(), ['fase' => $fase['chave']], '#necessidades')) ?>" aria-label="<?= esc($dica) ?>">
                                                <span class="barra-nome"><?= esc($fase['rotulo']) ?></span>
                                                <span class="barra-trilho" aria-hidden="true">
                                                    <span class="barra-feita" style="width: <?= $pct ?>%"></span>
                                                </span>
                                                <span class="barra-valor">
                                                    <?php if ($fase['pendentes'] === 0): ?>
                                                        ✓ <?= $fase['feitas'] ?>/<?= $fase['total'] ?>
                                                    <?php else: ?>
                                                        <?= $fase['feitas'] ?>/<?= $fase['total'] ?>
                                                    <?php endif; ?>
                                                    <?php if ($fase['atrasadas'] > 0): ?>
                                                        <em><?= $fase['atrasadas'] ?> atrasada<?= $fase['atrasadas'] === 1 ? '' : 's' ?></em>
                                                    <?php endif; ?>
                                                </span>
                                                <span class="barra-dica" role="tooltip"><?= esc($dica) ?></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                                <p class="grafico-nota">Cada barra mostra quanto da fase já foi resolvido. Clique para ver os itens.</p>
                            </article>
                        <?php endif; ?>

                        <!-- PRÓXIMAS ATIVIDADES (tudo que tem data) -->
                        <article class="panel">
                            <div class="panel-header">
                                <div>
                                    <p class="eyebrow">Da exposição</p>
                                    <h2>Próximas atividades</h2>
                                </div>
                                <a href="calendario?evento=<?= esc(slugDaExposicao($foco->id())) ?>" class="text-link">Ver no calendário →</a>
                            </div>

                            <?php if ($proximas === []): ?>
                                <div class="empty-state">
                                    <div class="empty-icon">◷</div>
                                    <p>Nada com data pela frente nesta exposição.</p>
                                </div>
                            <?php else: ?>
                                <ol class="lista-datas">
                                    <?php foreach ($proximas as $item): ?>
                                        <li class="estado-<?= esc($item['estado']) ?> grupo-<?= esc($item['grupo']) ?>">
                                            <span class="event-date">
                                                <strong><?= esc(substr($item['data'], 8, 2)) ?></strong>
                                                <span><?= esc(mesAbreviado($item['data'])) ?></span>
                                            </span>
                                            <a href="<?= esc($linkPagina($item['link'])) ?>" class="lista-datas-texto">
                                                <small><?= esc($item['categoria']) ?><?= $item['horario'] ? ' · ' . esc($item['horario']) : '' ?></small>
                                                <strong><?= esc($item['titulo']) ?></strong>
                                            </a>
                                            <?php if ($item['estado'] !== 'marco'): ?>
                                                <span class="estado-tag <?= esc($item['estado']) ?>"><?= esc($item['rotuloEstado']) ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                        </article>

                        <?php endif; ?>

                    </div>

                    <aside class="inicio-lateral">

                        <!-- ALERTAS (todos os eventos da galeria) -->
                        <article class="panel alert-panel" id="alertas">
                            <div class="panel-header">
                                <div>
                                    <p class="eyebrow">Atenção</p>
                                    <h2>Alertas</h2>
                                </div>
                                <?php if ($alertas !== []): ?>
                                    <span class="alert-symbol"><?= count($alertas) ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($alertas === []): ?>
                                <div class="all-clear">
                                    <span class="all-clear-icon">✓</span>
                                    <div>
                                        <strong>Tudo em ordem.</strong>
                                        <p>Nenhuma pendência atrasada ou urgente.</p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="alert-list">
                                    <?php foreach ($alertas as $i => $alerta): ?>
                                        <?php if ($i === 5): ?>
                                            <details class="alertas-mais">
                                                <summary>Ver todos os <?= count($alertas) ?></summary>
                                        <?php endif; ?>
                                        <a href="<?= esc(linkExposicao($alerta['_plano']->id(), [], '#item-' . (int) $alerta['id'])) ?>" class="alert-card">
                                            <strong><?= esc($alerta['titulo'] ?? '') ?></strong>
                                            <span>
                                                <?= esc($alerta['_motivo']) ?>
                                                <?= !empty($alerta['prazo']) ? '· ' . esc(dataHoraBr($alerta['prazo'], $alerta['horario'] ?? null)) : '' ?>
                                            </span>
                                            <?php $info = $infoDoEvento($alerta['_plano']); ?>
                                            <small class="evento-do-item" style="--cor-tipo: <?= esc($info['cor']) ?>"><?= esc($info['nome']) ?><?= $info['projeto']['chave'] !== Projetos::EXPOSICOES ? ' · ' . esc($info['projeto']['nome']) : '' ?></small>
                                        </a>
                                    <?php endforeach; ?>
                                    <?php if (count($alertas) > 5): ?>
                                            </details>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </article>

                        <!-- TAMBÉM NA GALERIA: próximos eventos dos outros projetos -->
                        <article class="panel tambem-na-galeria">
                            <div class="panel-header">
                                <div>
                                    <p class="eyebrow">Também na galeria</p>
                                    <h2>Próximos eventos</h2>
                                </div>
                                <a href="calendario" class="text-link">Calendário →</a>
                            </div>

                            <?php if ($tambem === []): ?>
                                <p class="lateral-vazio">Nenhum evento dos outros projetos marcado.</p>
                            <?php else: ?>
                                <ul class="lista-tambem">
                                    <?php foreach (array_slice($tambem, 0, 5) as $plano): ?>
                                        <?php
                                        $info = $infoDoEvento($plano);
                                        $r = $plano->resumo();
                                        $dia = (string) ($plano->agenda['abertura'] ?? '');
                                        ?>
                                        <li style="--cor-tipo: <?= esc($info['cor']) ?>">
                                            <a href="<?= esc(linkExposicao($plano->id())) ?>">
                                                <span class="tambem-dia">
                                                    <?php if ($dia !== ''): ?>
                                                        <strong><?= esc(substr($dia, 8, 2)) ?></strong>
                                                        <span><?= esc(mesAbreviado($dia)) ?></span>
                                                    <?php else: ?>
                                                        <strong>?</strong>
                                                    <?php endif; ?>
                                                </span>
                                                <span class="tambem-texto">
                                                    <small><?= esc(($info['projeto']['icone'] ?? '') . ' ' . $info['projeto']['nome']) ?><?= !empty($plano->agenda['horario']) ? ' · ' . esc(str_replace(':', 'h', substr((string) $plano->agenda['horario'], 0, 5))) : '' ?></small>
                                                    <strong><?= esc($info['nome']) ?></strong>
                                                    <span class="tambem-andamento<?= $r['atrasadas'] > 0 ? ' com-atraso' : '' ?>">
                                                        <?= $r['total'] > 0 ? $r['concluidas'] . ' de ' . $r['total'] . ' prontos' . ($r['atrasadas'] > 0 ? ' · ' . $r['atrasadas'] . ' atrasado' . ($r['atrasadas'] === 1 ? '' : 's') : '') : 'checklist vazio' ?>
                                                    </span>
                                                </span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </article>

                        <!-- ATRIBUÍDAS A MIM (só aparece se houver) -->
                        <?php if ($minhas !== []): ?>
                            <article class="panel" id="suas-pendencias">
                                <div class="panel-header">
                                    <div>
                                        <p class="eyebrow">Com você</p>
                                        <h2>Suas pendências</h2>
                                    </div>
                                    <span class="panel-count"><?= count($minhas) ?></span>
                                </div>
                                <ul class="lista-minhas">
                                    <?php foreach (array_slice($minhas, 0, 6) as $tarefa): ?>
                                        <li>
                                            <a href="<?= esc(linkExposicao($tarefa['_plano']->id(), [], '#item-' . (int) $tarefa['id'])) ?>">
                                                <strong><?= esc($tarefa['titulo'] ?? '') ?></strong>
                                                <span>
                                                    <?= esc(!empty($tarefa['prazo']) ? diaMes((string) $tarefa['prazo']) : 'Sem data') ?>
                                                    · <?= esc($infoDoEvento($tarefa['_plano'])['nome']) ?>
                                                </span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </article>
                        <?php endif; ?>

                        <article class="movement-card">
                            <div class="movement-decoration">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                            <p>IDEIA DO ELOS</p>
                            <h3>
                                Eventos não são apenas datas.
                                <span>São experiências em movimento.</span>
                            </h3>
                        </article>

                    </aside>

                </div>

            <?php endif; ?>

        </div>
    </main>
</div>

</body>
</html>
