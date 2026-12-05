<?php
require_once 'config.php';
$pdo = getConnection();

// Captura do filtro de Mês e Ano (padrão: mês e ano atuais)
$selected_month = isset($_GET['month']) ? str_pad((int)$_GET['month'], 2, '0', STR_PAD_LEFT) : date('m');
$selected_year  = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

if ((int)$selected_month < 1 || (int)$selected_month > 12) {
    $selected_month = date('m');
}

// Array auxiliar para nomes dos meses
$meses_nome = [
    '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março',
    '04' => 'Abril',   '05' => 'Maio',      '06' => 'Junho',
    '07' => 'Julho',   '08' => 'Agosto',    '09' => 'Setembro',
    '10' => 'Outubro', '11' => 'Novembro',  '12' => 'Dezembro'
];

// Ação: Salvar Nova Despesa ou Atualizar Existente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar'])) {
    $id           = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $data_despesa = $_POST['data_despesa'];
    $descricao    = mb_strtoupper(trim($_POST['descricao']), 'UTF-8');
    $status       = $_POST['status'];
    $tipo         = $_POST['tipo'];
    $valor        = (float)str_replace(',', '.', $_POST['valor']);
    $dono         = mb_strtoupper(trim($_POST['dono']), 'UTF-8');
    $fator        = $_POST['fator'];

    // Redireciona mantendo o mês/ano da despesa lançada ou do filtro ativo
    $redir_month = $_POST['filter_month'] ?? date('m', strtotime($data_despesa));
    $redir_year  = $_POST['filter_year'] ?? date('Y', strtotime($data_despesa));

    if ($id) {
        $stmt = $pdo->prepare("UPDATE despesas SET data_despesa = ?, descricao = ?, status = ?, tipo = ?, valor = ?, dono = ?, fator = ? WHERE id = ?");
        $stmt->execute([$data_despesa, $descricao, $status, $tipo, $valor, $dono, $fator, $id]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO despesas (data_despesa, descricao, status, tipo, valor, dono, fator) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$data_despesa, $descricao, $status, $tipo, $valor, $dono, $fator]);
        $redir_month = date('m', strtotime($data_despesa));
        $redir_year  = date('Y', strtotime($data_despesa));
    }

    header("Location: home-despesa.php?month={$redir_month}&year={$redir_year}");
    exit;
}

// Ação: Deletar Despesa
if (isset($_GET['deletar'])) {
    $id = (int)$_GET['deletar'];
    $stmt = $pdo->prepare("DELETE FROM despesas WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: home-despesa.php?month={$selected_month}&year={$selected_year}");
    exit;
}

// Ação: Alternar Status (Pago / Pendente) com um clique
if (isset($_GET['mudar_status'])) {
    $id = (int)$_GET['mudar_status'];
    $novo_status = ($_GET['st'] ?? '') === 'Pago' ? 'Pendente' : 'Pago';
    $stmt = $pdo->prepare("UPDATE despesas SET status = ? WHERE id = ?");
    $stmt->execute([$novo_status, $id]);
    header("Location: home-despesa.php?month={$selected_month}&year={$selected_year}");
    exit;
}

// Carregar registro para Edição no formulário superior
$despesaEdit = null;
if (isset($_GET['editar'])) {
    $stmt = $pdo->prepare("SELECT * FROM despesas WHERE id = ?");
    $stmt->execute([(int)$_GET['editar']]);
    $despesaEdit = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Consulta das despesas filtradas por Mês e Ano
$stmt = $pdo->prepare("SELECT * FROM despesas WHERE MONTH(data_despesa) = ? AND YEAR(data_despesa) = ? ORDER BY data_despesa DESC, id DESC");
$stmt->execute([$selected_month, $selected_year]);
$despesas = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'header.php';
?>

<style>
    .despesas-container {
        display: flex;
        flex-direction: column;
        gap: 30px;
        width: 100%;
        max-width: 100%;
    }

    .extrato-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 1px solid #f0f0f0;
    }

    .extrato-header h3 {
        margin: 0;
        color: #444;
        font-size: 20px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .extrato-filtro-form {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .extrato-filtro-form select,
    .extrato-filtro-form input[type="number"] {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 8px;
        background: #fafafa;
        font-size: 14px;
        color: #333;
        outline: none;
    }

    .extrato-filtro-form select:focus,
    .extrato-filtro-form input[type="number"]:focus {
        border-color: var(--accent-color);
        background: #fff;
    }

    .acoes-cell {
        display: flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
    }

    .btn-icon {
        padding: 6px 10px;
        border-radius: 6px;
        font-size: 12px;
        color: #fff;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: opacity 0.2s;
    }

    .btn-icon:hover {
        opacity: 0.85;
    }

    @media (max-width: 768px) {
        .extrato-header {
            flex-direction: column;
            align-items: flex-start;
        }
        .extrato-filtro-form {
            width: 100%;
        }
        .extrato-filtro-form select,
        .extrato-filtro-form input[type="number"],
        .extrato-filtro-form button {
            flex: 1;
        }
    }
</style>

<div class="despesas-container">

    <!-- FORMULÁRIO DE LANÇAMENTO E EDIÇÃO -->
    <div>
        <h1 class="page-title">
            <i class="fas fa-file-invoice-dollar"></i> 
            <?= $despesaEdit ? 'Editar Despesa (Home-Fabio&Gi)' : 'Lançar Despesa (Home-Fabio&Gi)' ?>
        </h1>

        <form method="POST" class="card" style="margin-bottom: 0;">
            <input type="hidden" name="id" value="<?= $despesaEdit['id'] ?? '' ?>">
            <input type="hidden" name="filter_month" value="<?= htmlspecialchars($selected_month) ?>">
            <input type="hidden" name="filter_year" value="<?= htmlspecialchars($selected_year) ?>">

            <div class="row" style="align-items: flex-end;">
                <div class="col form-group" style="min-width: 150px;">
                    <label>Data Vencimento</label>
                    <input type="date" name="data_despesa" class="form-control" required value="<?= $despesaEdit['data_despesa'] ?? date('Y-m-d') ?>">
                </div>
                
                <div class="col form-group" style="flex: 2; min-width: 200px;">
                    <label>Descrição (Selecione ou Digite)</label>
                    <input list="listaDescricao" name="descricao" class="form-control" required placeholder="Ex: CONTA DE LUZ" value="<?= htmlspecialchars($despesaEdit['descricao'] ?? '') ?>">
                    <datalist id="listaDescricao">
                        <option value="AGUA">
                        <option value="LUZ">
                        <option value="ALUGUEL CASA">
                        <option value="FATURA CARTÃO">
                        <option value="INTERNET">
                        <option value="MERCADO">
                        <option value="AÇOUGUE">
                        <option value="REMEDIO">
                    </datalist>
                </div>
                
                <div class="col form-group">
                    <label>Valor (R$)</label>
                    <input type="number" step="0.01" name="valor" class="form-control" required value="<?= $despesaEdit['valor'] ?? '' ?>">
                </div>
                
                <div class="col form-group">
                    <label>Dono (Selecione ou Digite)</label>
                    <input list="listaDono" name="dono" class="form-control" required placeholder="Ex: Home" value="<?= htmlspecialchars($despesaEdit['dono'] ?? '') ?>">
                    <datalist id="listaDono">
                        <option value="HOME">
                        <option value="PET">
                        <option value="FABIO">
                        <option value="GI">
                    </datalist>
                </div>
            </div>

            <div class="row">
                <div class="col form-group">
                    <label>Status</label>
                    <select name="status" class="form-control">
                        <option value="Pendente" <?= ($despesaEdit['status'] ?? '') === 'Pendente' ? 'selected' : '' ?>>Falta Pagar (Pendente)</option>
                        <option value="Pago" <?= ($despesaEdit['status'] ?? '') === 'Pago' ? 'selected' : '' ?>>Já Pago</option>
                    </select>
                </div>
                <div class="col form-group">
                    <label>Tipo</label>
                    <select name="tipo" class="form-control">
                        <option value="essencial" <?= ($despesaEdit['tipo'] ?? '') === 'essencial' ? 'selected' : '' ?>>Essencial</option>
                        <option value="não essencial" <?= ($despesaEdit['tipo'] ?? '') === 'não essencial' ? 'selected' : '' ?>>Não Essencial</option>
                    </select>
                </div>
                <div class="col form-group">
                    <label>Fator</label>
                    <select name="fator" class="form-control">
                        <option value="fixa" <?= ($despesaEdit['fator'] ?? '') === 'fixa' ? 'selected' : '' ?>>Fixa</option>
                        <option value="fixa-cartão" <?= ($despesaEdit['fator'] ?? '') === 'fixa-cartão' ? 'selected' : '' ?>>Fixa-Cartão</option>
                        <option value="fatura" <?= ($despesaEdit['fator'] ?? '') === 'fatura' ? 'selected' : '' ?>>Fatura</option>
                        <option value="variável" <?= ($despesaEdit['fator'] ?? '') === 'variável' ? 'selected' : '' ?>>Variável</option>
                    </select>
                </div>
                <div class="col form-group" style="display: flex; flex-direction: row; gap: 10px; align-items: flex-end;">
                    <button type="submit" name="salvar" class="btn btn-primary" style="flex: 1; height: 46px;">
                        <i class="fas fa-check"></i> <?= $despesaEdit ? 'Atualizar Despesa' : 'Lançar Despesa' ?>
                    </button>
                    <?php if ($despesaEdit): ?>
                        <a href="home-despesa.php?month=<?= htmlspecialchars($selected_month) ?>&year=<?= htmlspecialchars($selected_year) ?>" class="btn btn-warning" style="height: 46px; display: inline-flex; align-items: center;">
                            Cancelar
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- TABELA: EXTRATO DETALHADO COM FILTRO DE MÊS E ANO -->
    <div class="card">
        <div class="extrato-header">
            <h3>
                <i class="fas fa-receipt" style="color: var(--accent-color);"></i> 
                Estrato detalhado
            </h3>

            <form method="GET" class="extrato-filtro-form">
                <select name="month" onchange="this.form.submit()" aria-label="Filtrar por mês">
                    <?php foreach ($meses_nome as $num => $nome): ?>
                        <option value="<?= $num ?>" <?= $selected_month === $num ? 'selected' : '' ?>>
                            <?= $num ?> - <?= $nome ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="number" name="year" min="2020" max="<?= date('Y') + 2 ?>" value="<?= htmlspecialchars($selected_year) ?>" style="width: 95px;" aria-label="Filtrar por ano">

                <button type="submit" class="btn btn-primary" style="padding: 8px 16px;">
                    <i class="fas fa-filter"></i> Filtrar
                </button>
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Dia</th>
                        <th>Descrição</th>
                        <th>Status</th>
                        <th>Tipo</th>
                        <th>Valor Total</th>
                        <th>Dono</th>
                        <th>Fator</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($despesas)): ?>
                        <?php foreach($despesas as $d): ?>
                        <tr>
                            <td><strong><?= date('d', strtotime($d['data_despesa'])) ?></strong></td>
                            <td><?= htmlspecialchars($d['descricao']) ?></td>
                            <td>
                                <a href="?mudar_status=<?= $d['id'] ?>&st=<?= urlencode($d['status']) ?>&month=<?= htmlspecialchars($selected_month) ?>&year=<?= htmlspecialchars($selected_year) ?>" 
                                   title="Clique para alternar entre Pago e Pendente"
                                   style="text-decoration:none; padding: 4px 10px; border-radius: 6px; font-size:12px; font-weight: 500; color:#fff; background: <?= $d['status'] === 'Pago' ? '#4caf50' : '#e57373' ?>">
                                   <?= htmlspecialchars($d['status']) ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($d['tipo']) ?></td>
                            <td><strong>R$ <?= number_format((float)$d['valor'], 2, ',', '.') ?></strong></td>
                            <td><?= htmlspecialchars($d['dono']) ?></td>
                            <td><?= htmlspecialchars($d['fator']) ?></td>
                            <td class="acoes-cell">
                                <a href="?editar=<?= $d['id'] ?>&month=<?= htmlspecialchars($selected_month) ?>&year=<?= htmlspecialchars($selected_year) ?>" 
                                   class="btn-icon" 
                                   style="background-color: #ffb74d;" 
                                   title="Editar despesa (valor, status, descrição)">
                                    <i class="fas fa-pen"></i>
                                </a>
                                <a href="?deletar=<?= $d['id'] ?>&month=<?= htmlspecialchars($selected_month) ?>&year=<?= htmlspecialchars($selected_year) ?>" 
                                   class="btn-icon" 
                                   style="background-color: #e57373;" 
                                   onclick="return confirm('Excluir lançamento?')" 
                                   title="Excluir despesa">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 25px; color: #888;">
                                Nenhuma despesa lançada para <?= $meses_nome[$selected_month] ?> / <?= $selected_year ?>.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php include 'footer.php'; ?>