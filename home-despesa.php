<?php
require_once 'config.php';
$pdo = getConnection();

// Endpoint AJAX para executar git pull mediante senha
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'git_pull') {
    header('Content-Type: application/json; charset=utf-8');
    
    $senha_informada = $_POST['senha_git'] ?? '';
    $senha_correta   = '123456';

    if (!hash_equals($senha_correta, $senha_informada)) {
        echo json_encode([
            'success' => false,
            'message' => 'Senha incorreta. Atualização cancelada.'
        ]);
        exit;
    }

    if (!function_exists('shell_exec')) {
        echo json_encode([
            'success' => false,
            'message' => 'A função shell_exec() está desabilitada no php.ini do XAMPP.'
        ]);
        exit;
    }

    // Caminho fixo do projeto na máquina do cliente
    $caminho_projeto = 'C:\xampp\htdocs\cantinho_pets';

    if (!is_dir($caminho_projeto)) {
        echo json_encode([
            'success' => false,
            'message' => "Diretório do projeto não encontrado: {$caminho_projeto}"
        ]);
        exit;
    }

    // Executa o git pull diretamente na pasta do projeto
    $dir_projeto = escapeshellarg($caminho_projeto);
    $comando     = "git -C {$dir_projeto} pull 2>&1";
    $saida       = shell_exec($comando);

    if ($saida === null) {
        echo json_encode([
            'success' => false,
            'message' => 'Não foi possível executar o comando git. Verifique se o Git está instalado e no PATH do Windows.'
        ]);
        exit;
    }

    $sucesso = (stripos($saida, 'fatal:') === false && stripos($saida, 'error:') === false);

    echo json_encode([
        'success' => $sucesso,
        'message' => $sucesso ? 'Comando executado com sucesso!' : 'O Git retornou um aviso ou erro:',
        'output'  => trim($saida)
    ]);
    exit;
}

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

    .title-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        margin-bottom: 25px;
    }

    .title-bar .page-title {
        margin-bottom: 0;
    }

    /* Botão discreto de sincronização Git */
    .btn-git-discrete {
        background: transparent;
        border: 1px solid #e0e0e0;
        color: #999;
        width: 34px;
        height: 34px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 13px;
        transition: all 0.25s ease;
    }

    .btn-git-discrete:hover {
        color: var(--accent-color);
        border-color: var(--accent-color);
        background: #fff;
        box-shadow: 0 2px 6px rgba(0,0,0,0.06);
    }

    /* Modal Git Pull */
    .git-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.45);
        z-index: 9999;
        align-items: center;
        justify-content: center;
        padding: 15px;
    }

    .git-modal-backdrop.open {
        display: flex;
    }

    .git-modal-box {
        background: #fff;
        width: 100%;
        max-width: 420px;
        border-radius: 14px;
        padding: 24px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.18);
        border-top: 4px solid var(--accent-color);
        animation: modalFadeIn 0.2s ease;
    }

    @keyframes modalFadeIn {
        from { opacity: 0; transform: translateY(-10px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .git-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .git-modal-header h3 {
        font-size: 16px;
        color: #333;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .git-modal-close {
        background: none;
        border: none;
        font-size: 18px;
        color: #999;
        cursor: pointer;
    }

    .git-output-box {
        display: none;
        margin-top: 15px;
        padding: 12px;
        border-radius: 8px;
        font-size: 12px;
        font-family: Consolas, monospace;
        white-space: pre-wrap;
        word-break: break-word;
        max-height: 180px;
        overflow-y: auto;
    }

    .git-output-success {
        background: #e8f5e9;
        color: #1b5e20;
        border: 1px solid #c8e6c9;
    }

    .git-output-error {
        background: #ffebee;
        color: #b71c1c;
        border: 1px solid #ffcdd2;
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
        <div class="title-bar">
            <h1 class="page-title">
                <i class="fas fa-file-invoice-dollar"></i> 
                <?= $despesaEdit ? 'Editar Despesa (Home-Fabio&Gi)' : 'Lançar Despesa (Home-Fabio&Gi)' ?>
            </h1>

            <!-- Botão Discreto para Git Pull -->
            <button type="button" class="btn-git-discrete" id="openGitModalBtn" title="Atualizar sistema (Git Pull)">
                <i class="fas fa-sync-alt"></i>
            </button>
        </div>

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

<!-- MODAL DE SENHA PARA GIT PULL -->
<div class="git-modal-backdrop" id="gitModalBackdrop">
    <div class="git-modal-box">
        <div class="git-modal-header">
            <h3><i class="fab fa-git-alt" style="color: var(--accent-color);"></i> Atualizar Projeto (Git Pull)</h3>
            <button type="button" class="git-modal-close" id="closeGitModalBtn" aria-label="Fechar">×</button>
        </div>

        <form id="gitPullForm">
            <div class="form-group" style="margin-bottom: 12px;">
                <label for="senhaGitInput">Digite a senha de autorização:</label>
                <input type="password" id="senhaGitInput" name="senha_git" class="form-control" placeholder="••••••" required autocomplete="off">
            </div>

            <button type="submit" class="btn btn-primary" id="btnExecutarGit" style="width: 100%;">
                <i class="fas fa-cloud-download-alt"></i> Executar Atualização
            </button>
        </form>

        <div class="git-output-box" id="gitOutputBox"></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const openBtn    = document.getElementById('openGitModalBtn');
    const closeBtn   = document.getElementById('closeGitModalBtn');
    const backdrop   = document.getElementById('gitModalBackdrop');
    const gitForm    = document.getElementById('gitPullForm');
    const senhaInput = document.getElementById('senhaGitInput');
    const outputBox  = document.getElementById('gitOutputBox');
    const submitBtn  = document.getElementById('btnExecutarGit');

    const abrirModal = () => {
        backdrop.classList.add('open');
        senhaInput.value = '';
        outputBox.style.display = 'none';
        outputBox.textContent = '';
        setTimeout(() => senhaInput.focus(), 100);
    };

    const fecharModal = () => {
        backdrop.classList.remove('open');
    };

    openBtn.addEventListener('click', abrirModal);
    closeBtn.addEventListener('click', fecharModal);
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) fecharModal();
    });

    gitForm.addEventListener('submit', async (e) => {
        e.preventDefault();

        const formData = new FormData();
        formData.append('action', 'git_pull');
        formData.append('senha_git', senhaInput.value);

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Atualizando...';
        outputBox.style.display = 'none';

        try {
            const response = await fetch('home-despesa.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            outputBox.style.display = 'block';
            outputBox.className = 'git-output-box ' + (data.success ? 'git-output-success' : 'git-output-error');
            outputBox.textContent = data.output ? `${data.message}\n\n${data.output}` : data.message;

            if (data.success) {
                senhaInput.value = '';
            }
        } catch (err) {
            outputBox.style.display = 'block';
            outputBox.className = 'git-output-box git-output-error';
            outputBox.textContent = 'Erro de comunicação ao tentar executar o git pull.';
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-cloud-download-alt"></i> Executar Atualização';
        }
    });
});
</script>

<?php include 'footer.php'; ?>