<?php
require_once 'config.php';
$pdo = getConnection();

// Versionamento Semântico do Sistema (MAJOR.MINOR.PATCH)
define('APP_VERSION', '1.1.1');

// Filtros de Mês e Ano
$selected_month = $_GET['month'] ?? date('Y-m');
$selected_year  = $_GET['year'] ?? date('Y');
$month_label    = date('m/Y', strtotime($selected_month . '-01'));

try {
    // 1. Resumo Geral dos Cards Superiores
    $stmt_totais = $pdo->prepare("SELECT tipo, COUNT(*) as qtd, SUM(valor) as total FROM vendas WHERE DATE_FORMAT(data_venda, '%Y-%m') = ? GROUP BY tipo");
    $stmt_totais->execute([$selected_month]);
    $status_data = $stmt_totais->fetchAll();

    $qtd_pagos = 0; $valor_pagos = 0;
    $qtd_fiados = 0; $valor_fiados = 0;

    foreach ($status_data as $row) {
        if ($row['tipo'] === 'pago') { $qtd_pagos = (int)$row['qtd']; $valor_pagos = (float)$row['total']; }
        if ($row['tipo'] === 'fiado') { $qtd_fiados = (int)$row['qtd']; $valor_fiados = (float)$row['total']; }
    }

    $total_mes    = $valor_pagos + $valor_fiados;
    $qtd_servicos = $qtd_pagos + $qtd_fiados;

    // 2. Vendas por dia do mês (Apenas PAGOS)
    $stmt = $pdo->prepare("SELECT DATE(data_venda) as dia, SUM(valor) as total FROM vendas WHERE DATE_FORMAT(data_venda, '%Y-%m') = ? AND tipo != 'fiado' GROUP BY dia ORDER BY dia");
    $stmt->execute([$selected_month]);
    $vendas_por_dia = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2.1 Faturamento Total por dia do mês (PAGOS + FIADOS)
    $stmt = $pdo->prepare("SELECT DATE(data_venda) as dia, SUM(valor) as total FROM vendas WHERE DATE_FORMAT(data_venda, '%Y-%m') = ? GROUP BY dia ORDER BY dia");
    $stmt->execute([$selected_month]);
    $faturamento_total_dia_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Atendimentos/Serviços por dia do mês
    $stmt = $pdo->prepare("SELECT DATE(data_venda) as dia, COUNT(id) as atendimentos FROM vendas WHERE DATE_FORMAT(data_venda, '%Y-%m') = ? GROUP BY dia ORDER BY dia");
    $stmt->execute([$selected_month]);
    $atendimentos_dia_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Estruturação das datas
    $date_start = new DateTime($selected_month . '-01');
    $date_end   = new DateTime($selected_month . '-01');
    $date_end->modify('last day of this month');
    $days = [];
    $totais_por_dia = [];
    $faturamento_total_por_dia = [];
    $atendimentos_por_dia = [];

    $period = new DatePeriod($date_start, new DateInterval('P1D'), $date_end->modify('+1 day'));

    $map_vendas = [];
    foreach ($vendas_por_dia as $row) { $map_vendas[$row['dia']] = (float)$row['total']; }

    $map_faturamento_total = [];
    foreach ($faturamento_total_dia_raw as $row) { $map_faturamento_total[$row['dia']] = (float)$row['total']; }

    $map_atendimentos = [];
    foreach ($atendimentos_dia_raw as $row) { $map_atendimentos[$row['dia']] = (int)$row['atendimentos']; }

    foreach ($period as $dt) {
        $d = $dt->format('Y-m-d');
        $days[] = $dt->format('d');
        $totais_por_dia[] = isset($map_vendas[$d]) ? round($map_vendas[$d], 2) : 0.00;
        $faturamento_total_por_dia[] = isset($map_faturamento_total[$d]) ? round($map_faturamento_total[$d], 2) : 0.00;
        $atendimentos_por_dia[] = isset($map_atendimentos[$d]) ? $map_atendimentos[$d] : 0;
    }

    // 4. Vendas por mês do ano selecionado
    $stmt = $pdo->prepare("SELECT DATE_FORMAT(data_venda, '%m') as mes, COALESCE(SUM(valor), 0) as total FROM vendas WHERE DATE_FORMAT(data_venda, '%Y') = ? GROUP BY mes ORDER BY mes");
    $stmt->execute([$selected_year]);
    $vendas_por_mes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $monthly_map = [];
    foreach ($vendas_por_mes as $row) { $monthly_map[$row['mes']] = (float)$row['total']; }

    $monthly_labels = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    $monthly_totals = [];
    for ($i = 1; $i <= 12; $i++) {
        $mes = str_pad($i, 2, '0', STR_PAD_LEFT);
        $monthly_totals[] = isset($monthly_map[$mes]) ? round($monthly_map[$mes], 2) : 0.00;
    }

    // 5. Top Serviços do Mês
    $stmt = $pdo->prepare("
        SELECT p.id, p.nome, COUNT(v.id) as qtd, SUM(v.valor) as total_servico
        FROM vendas v
        JOIN produtos p ON v.produto_id = p.id
        WHERE DATE_FORMAT(v.data_venda, '%Y-%m') = ?
        GROUP BY p.id
        ORDER BY qtd DESC, total_servico DESC
        LIMIT 10
    ");
    $stmt->execute([$selected_month]);
    $top_servicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $error = "Erro ao buscar dados: " . $e->getMessage();
    $days = []; $totais_por_dia = []; $faturamento_total_por_dia = []; $atendimentos_por_dia = [];
    $monthly_labels = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    $monthly_totals = array_fill(0, 12, 0.00);
    $top_servicos = [];
}

include 'header.php';
?>

<style>
    .dashboard-container {
        display: flex;
        flex-direction: column;
        gap: 20px;
        width: 100%;
        max-width: 100%;
    }

    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr auto;
        gap: 15px;
        width: 100%;
        align-items: flex-end;
    }

    /* Grid simétrico de 2 colunas para encaixe equilibrado dos gráficos */
    .charts-grid-balanced {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 20px;
        width: 100%;
        margin-bottom: 10px;
    }

    .chart-full-width {
        grid-column: 1 / -1;
    }

    @media (max-width: 992px) {
        .form-grid { grid-template-columns: 1fr; }
        .charts-grid-balanced { grid-template-columns: 1fr; }
    }

    .chart-container {
        background: var(--bg-card);
        padding: 22px 24px;
        border-radius: 14px;
        border: 1px solid var(--border-soft);
        box-shadow: var(--shadow-soft);
        width: 100%;
        display: flex;
        flex-direction: column;
    }

    .chart-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 10px;
        margin-bottom: 16px;
    }

    .chart-container h3 {
        font-size: 15px;
        font-weight: 600;
        color: var(--text-main);
        margin-bottom: 3px;
    }

    .chart-container p {
        font-size: 12px;
        color: var(--text-muted);
        margin: 0;
    }

    .chart-tag {
        font-size: 11px;
        font-weight: 500;
        padding: 3px 10px;
        border-radius: 20px;
        background: #F4F1F3;
        color: var(--text-muted);
        white-space: nowrap;
    }

    .canvas-wrap {
        position: relative;
        height: 280px;
        width: 100%;
        flex-grow: 1;
    }

    /* Rodapé com Versionamento Semântico */
    .dashboard-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        padding: 14px 20px;
        margin-top: 4px;
        margin-bottom: 10px;
        background: var(--bg-card);
        border: 1px solid var(--border-soft);
        border-radius: 12px;
        box-shadow: var(--shadow-soft);
        font-size: 13px;
        color: var(--text-muted);
    }

    .version-badge {
        background-color: var(--accent-soft);
        color: var(--bg-sidebar);
        border: 1px solid #EBD3DC;
        padding: 4px 12px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 12px;
        letter-spacing: 0.3px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .error-alert {
        background: #FEF2F2;
        color: #991B1B;
        border: 1px solid #FECACA;
        padding: 14px 16px;
        border-radius: 10px;
        margin-bottom: 18px;
        font-size: 14px;
    }
</style>

<div class="dashboard-container">

    <!-- SEÇÃO 1: FILTROS E ALERTAS -->
    <div>
        <h1 class="page-title"><i class="fas fa-chart-line"></i> Dashboard Interativo</h1>

        <?php if (isset($error)): ?>
            <div class="error-alert">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="GET" class="card form-grid" style="margin-bottom: 0;">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="month">Análise Mensal (Gráficos Diários)</label>
                <input type="month" id="month" name="month" class="form-control" value="<?= htmlspecialchars($selected_month) ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="year">Análise Anual (Gráfico de Meses)</label>
                <input type="number" id="year" name="year" class="form-control" min="2020" max="<?= date('Y') + 1 ?>" step="1" value="<?= htmlspecialchars($selected_year) ?>">
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="height: 44px; width: 100%; min-width: 150px;">
                    <i class="fas fa-filter"></i> Aplicar Filtros
                </button>
            </div>
        </form>
    </div>

    <!-- SEÇÃO 2: CARDS DE RESUMO -->
    <div class="dash-cards" style="margin-bottom: 0;">
        <div class="dash-card">
            <div class="dash-card-header">
                <h3>Faturamento Total (Mês)</h3>
                <span class="icon-pill" style="background: #F9EDF2; color: #C85A82;">
                    <i class="fas fa-wallet"></i>
                </span>
            </div>
            <h2>R$ <?= number_format($total_mes, 2, ',', '.') ?></h2>
            <span class="dash-card-sub">Referência: <?= htmlspecialchars($month_label) ?></span>
        </div>

        <div class="dash-card">
            <div class="dash-card-header">
                <h3>Atendimentos (Mês)</h3>
                <span class="icon-pill" style="background: #EEF2FF; color: #6366F1;">
                    <i class="fas fa-cut"></i>
                </span>
            </div>
            <h2><?= $qtd_servicos ?></h2>
            <span class="dash-card-sub">Serviços registrados</span>
        </div>

        <div class="dash-card">
            <div class="dash-card-header">
                <h3>Recebido (Pagos)</h3>
                <span class="icon-pill" style="background: #ECFDF5; color: #10B981;">
                    <i class="fas fa-check-circle"></i>
                </span>
            </div>
            <h2>R$ <?= number_format($valor_pagos, 2, ',', '.') ?></h2>
            <span class="dash-card-sub"><?= $qtd_pagos ?> <?= $qtd_pagos === 1 ? 'venda quitada' : 'vendas quitadas' ?></span>
        </div>

        <div class="dash-card">
            <div class="dash-card-header">
                <h3>A Receber (Fiados)</h3>
                <span class="icon-pill" style="background: #FFFBEB; color: #F59E0B;">
                    <i class="fas fa-clock"></i>
                </span>
            </div>
            <h2>R$ <?= number_format($valor_fiados, 2, ',', '.') ?></h2>
            <span class="dash-card-sub"><?= $qtd_fiados ?> <?= $qtd_fiados === 1 ? 'lançamento em aberto' : 'lançamentos em aberto' ?></span>
        </div>
    </div>

    <!-- SEÇÃO 3: GRÁFICOS ENCAIXADOS EM GRID 2x2 + BASE LARGA -->
    <div class="charts-grid-balanced">

        <!-- Gráfico 1: Faturamento Total Diário (Pagos + Fiados) -->
        <div class="chart-container">
            <div class="chart-header">
                <div>
                    <h3>Movimento Total Diário</h3>
                    <p>Soma de tudo que foi gerado por dia (caixa + fiados).</p>
                </div>
                <span class="chart-tag"><?= htmlspecialchars($month_label) ?></span>
            </div>
            <div class="canvas-wrap">
                <canvas id="chartFaturamentoTotalDia"></canvas>
            </div>
        </div>

        <!-- Gráfico 2: Vendas Diárias (Apenas Pagos) -->
        <div class="chart-container">
            <div class="chart-header">
                <div>
                    <h3>Vendas Diárias (Pagos)</h3>
                    <p>Entradas liquidadas no caixa por dia.</p>
                </div>
                <span class="chart-tag"><?= htmlspecialchars($month_label) ?></span>
            </div>
            <div class="canvas-wrap">
                <canvas id="chartVendasDia"></canvas>
            </div>
        </div>

        <!-- Gráfico 3: Volume de Atendimentos -->
        <div class="chart-container">
            <div class="chart-header">
                <div>
                    <h3>Volume de Atendimentos</h3>
                    <p>Quantidade de serviços executados diariamente.</p>
                </div>
                <span class="chart-tag"><?= htmlspecialchars($month_label) ?></span>
            </div>
            <div class="canvas-wrap">
                <canvas id="chartAtendimentosDia"></canvas>
            </div>
        </div>

        <!-- Gráfico 4: Top Serviços -->
        <div class="chart-container">
            <div class="chart-header">
                <div>
                    <h3>Top Serviços</h3>
                    <p>Serviços mais realizados no mês.</p>
                </div>
                <span class="chart-tag"><?= htmlspecialchars($month_label) ?></span>
            </div>
            <div class="canvas-wrap">
                <canvas id="chartTopServicos"></canvas>
            </div>
        </div>

        <!-- Gráfico 5: Comparativo Mensal (Largura total na base) -->
        <div class="chart-container chart-full-width">
            <div class="chart-header">
                <div>
                    <h3>Comparativo Mensal</h3>
                    <p>Visão geral de faturamento (pagos + fiados) ao longo dos meses.</p>
                </div>
                <span class="chart-tag"><?= htmlspecialchars($selected_year) ?></span>
            </div>
            <div class="canvas-wrap">
                <canvas id="chartVendasMes"></canvas>
            </div>
        </div>

    </div>

    <!-- RODAPÉ COM VERSIONAMENTO SEMÂNTICO -->
    <footer class="dashboard-footer">
        <span><i class="fas fa-paw" style="color: var(--accent-color);"></i> Cantinho Pets & Home-Fabio&Gi</span>
        <span class="version-badge" title="Versionamento Semântico (MAJOR.MINOR.PATCH)">
            <i class="fas fa-code-branch"></i> Versão <?= htmlspecialchars(APP_VERSION) ?>
        </span>
    </footer>

</div>

<!-- PREPARAÇÃO DOS DADOS PARA O CHART.JS -->
<script>
    const labelsDias = <?= json_encode($days, JSON_UNESCAPED_UNICODE) ?>;
    const totaisDias = <?= json_encode($totais_por_dia) ?>;
    const faturamentoTotalDias = <?= json_encode($faturamento_total_por_dia) ?>;
    const atendimentosDias = <?= json_encode($atendimentos_por_dia) ?>;

    const servicosLabels = <?= json_encode(array_column($top_servicos, 'nome'), JSON_UNESCAPED_UNICODE) ?>;
    const servicosQtd = <?= json_encode(array_map('intval', array_column($top_servicos, 'qtd'))) ?>;

    const monthlyLabels = <?= json_encode($monthly_labels, JSON_UNESCAPED_UNICODE) ?>;
    const monthlyTotals = <?= json_encode($monthly_totals) ?>;

    // Paleta moderna e suave
    const colorRose       = '#C85A82';
    const colorEmerald    = '#10B981';
    const colorIndigo     = '#6366F1';
    const colorIndigoSoft = 'rgba(99, 102, 241, 0.14)';
    const colorAmber      = '#F59E0B';
    const gridColor       = '#F1ECEF';
    const tickColor       = '#6B6368';

    const formatBRL = (value) => 'R$ ' + Number(value).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    const currencyScales = {
        x: { grid: { display: false }, ticks: { color: tickColor } },
        y: {
            beginAtZero: true,
            grid: { color: gridColor },
            ticks: {
                color: tickColor,
                callback: (value) => 'R$ ' + Number(value).toLocaleString('pt-BR')
            }
        }
    };

    const currencyTooltip = {
        callbacks: {
            label: (ctx) => ` ${ctx.dataset.label}: ${formatBRL(ctx.parsed.y)}`
        }
    };

    // 1. Gráfico Movimento Total Diário (Pagos + Fiados)
    new Chart(document.getElementById('chartFaturamentoTotalDia').getContext('2d'), {
        type: 'bar',
        data: {
            labels: labelsDias,
            datasets: [{
                label: 'Total Gerado',
                data: faturamentoTotalDias,
                backgroundColor: colorEmerald,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: currencyTooltip },
            scales: currencyScales
        }
    });

    // 2. Gráfico Vendas Diárias (Apenas Pagos)
    new Chart(document.getElementById('chartVendasDia').getContext('2d'), {
        type: 'bar',
        data: {
            labels: labelsDias,
            datasets: [{
                label: 'Recebido no Caixa',
                data: totaisDias,
                backgroundColor: colorRose,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: currencyTooltip },
            scales: currencyScales
        }
    });

    // 3. Gráfico Volume de Atendimentos
    new Chart(document.getElementById('chartAtendimentosDia').getContext('2d'), {
        type: 'line',
        data: {
            labels: labelsDias,
            datasets: [{
                label: 'Atendimentos',
                data: atendimentosDias,
                borderColor: colorIndigo,
                backgroundColor: colorIndigoSoft,
                borderWidth: 2.5,
                tension: 0.4,
                fill: true,
                pointRadius: 3.5,
                pointBackgroundColor: '#fff',
                pointBorderColor: colorIndigo,
                pointBorderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false }, ticks: { color: tickColor } },
                y: { beginAtZero: true, grid: { color: gridColor }, ticks: { precision: 0, color: tickColor } }
            }
        }
    });

    // 4. Gráfico Top Serviços
    new Chart(document.getElementById('chartTopServicos').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: servicosLabels,
            datasets: [{
                data: servicosQtd,
                backgroundColor: [
                    '#C85A82', '#E08AA8', '#6366F1', '#10B981', '#F59E0B',
                    '#8C3B5B', '#94A3B8', '#14B8A6', '#A78BFA', '#FB7185'
                ],
                borderWidth: 2,
                borderColor: '#fff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '66%',
            plugins: {
                legend: {
                    position: 'right',
                    labels: { boxWidth: 12, color: tickColor, padding: 12 }
                }
            }
        }
    });

    // 5. Gráfico Comparativo Mensal
    new Chart(document.getElementById('chartVendasMes').getContext('2d'), {
        type: 'bar',
        data: {
            labels: monthlyLabels,
            datasets: [{
                label: 'Faturamento Mensal',
                data: monthlyTotals,
                backgroundColor: colorAmber,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: currencyTooltip },
            scales: currencyScales
        }
    });
</script>

<?php include 'footer.php'; ?>