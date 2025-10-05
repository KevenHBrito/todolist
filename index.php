<?php
// index.php
// Sistema de Tarefas - Single File
// Ajuste estas credenciais conforme seu ambiente
$dbHost = '127.0.0.1';
$dbUser = 'root';
$dbPass = '';       // coloque a senha do seu MySQL
$dbName = 'todo_app';

// --- Conexão PDO (usa banco default mysql para criar o banco caso necessário) ---
try {
    // conecta ao servidor sem selecionar um DB para criar o banco se não existir
    $pdo = new PDO("mysql:host=$dbHost;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // criar o banco se não existir
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    // conectar já ao banco criado
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // criar tabela tasks se não existir
    $pdo->exec("CREATE TABLE IF NOT EXISTS `tasks` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `title` VARCHAR(255) NOT NULL,
        `description` TEXT NULL,
        `is_done` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
} catch (PDOException $e) {
    http_response_code(500);
    echo "Erro de conexão/instalação do DB: " . htmlspecialchars($e->getMessage());
    exit;
}

// --- API AJAX (todas as ações POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];

    try {
        if ($action === 'create') {
            $title = trim($_POST['title'] ?? '');
            $desc  = trim($_POST['description'] ?? '');
            if ($title === '') {
                echo json_encode(['success' => false, 'message' => 'Título é obrigatório.']);
                exit;
            }
            $stmt = $pdo->prepare("INSERT INTO tasks (title, description) VALUES (:title, :desc)");
            $stmt->execute([':title' => $title, ':desc' => $desc]);
            $id = $pdo->lastInsertId();
            echo json_encode(['success' => true, 'id' => (int)$id]);
            exit;
        }

        if ($action === 'list') {
            $stmt = $pdo->query("SELECT id, title, description, is_done, created_at FROM tasks ORDER BY created_at DESC");
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'tasks' => $tasks]);
            exit;
        }

        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $new = isset($_POST['is_done']) ? (int)$_POST['is_done'] : null;
            if ($id <= 0 || ($new !== 0 && $new !== 1 && $new !== null)) {
                echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
                exit;
            }
            // if new provided set else toggle
            if ($new === 0 || $new === 1) {
                $stmt = $pdo->prepare("UPDATE tasks SET is_done = :is_done WHERE id = :id");
                $stmt->execute([':is_done' => $new, ':id' => $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE tasks SET is_done = 1 - is_done WHERE id = :id");
                $stmt->execute([':id' => $id]);
            }
            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID inválido.']);
                exit;
            }
            $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = :id");
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true]);
            exit;
        }

        // ação desconhecida
        echo json_encode(['success' => false, 'message' => 'Ação inválida.']);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erro de DB: ' . $e->getMessage()]);
        exit;
    }
}
?>

<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <title>Lista de Tarefas - PHP + MySQL + AJAX</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">

  <!-- Bootstrap 5 CDN -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

  <!-- Opcional: ícones -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>

  <style>
    /* Estilo leve inspirado em AdminLTE: cards, sidebar-like feel */
    body { background:#f4f6f9; }
    .app-container { max-width: 960px; margin: 24px auto; }
    .task-done { text-decoration: line-through; color: #6c757d; }
    .card-header .btn { float: right; }
    .small-muted { font-size: .85rem; color: #6c757d; }
  </style>
</head>
<body>
  <div class="app-container">
    <div class="card shadow-sm">
      <div class="card-header bg-white">
        <h4 class="card-title d-inline">Lista de Tarefas</h4>
        <small class="small-muted ms-2">PHP + MySQL + AJAX</small>
      </div>

      <div class="card-body">
        <!-- Form de criação -->
        <form id="taskForm" class="row g-2 mb-3">
          <div class="col-md-5">
            <input type="text" id="title" name="title" class="form-control" placeholder="Título da tarefa" required>
          </div>
          <div class="col-md-5">
            <input type="text" id="description" name="description" class="form-control" placeholder="Descrição (opcional)">
          </div>
          <div class="col-md-2 d-grid">
            <button class="btn btn-primary" type="submit"><i class="fa fa-plus"></i> Adicionar</button>
          </div>
        </form>

        <!-- Lista -->
        <div id="alertPlaceholder"></div>

        <div class="table-responsive">
          <table class="table table-hover align-middle" id="tasksTable">
            <thead class="table-light">
              <tr>
                <th>Título</th>
                <th>Descrição</th>
                <th>Criada</th>
                <th style="width:170px">Ações</th>
              </tr>
            </thead>
            <tbody id="tasksBody">
              <!-- preenchido por JS -->
            </tbody>
          </table>
        </div>
      </div>

      <div class="card-footer bg-white small-muted">
        Entrega e apresentação: subir no GitHub (repositório público) e publicar link no comentário particular.
      </div>
    </div>
  </div>

  <!-- Bootstrap & dependências -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Usamos fetch + um pouco de utilitários JS -->
  <script>
    async function api(action, data = {}) {
      const form = new FormData();
      form.append('action', action);
      for (const k in data) {
        form.append(k, data[k]);
      }
      const res = await fetch(location.href, {
        method: 'POST',
        body: form
      });
      return res.json();
    }

    function showAlert(msg, type = 'success', timeout = 3000) {
      const id = 'a' + Date.now();
      const html = `
        <div id="${id}" class="alert alert-${type} alert-dismissible fade show" role="alert">
          ${msg}
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>`;
      document.getElementById('alertPlaceholder').innerHTML = html;
      if (timeout) setTimeout(()=>{ const e = document.getElementById(id); if(e) e.remove(); }, timeout);
    }

    function renderTasks(tasks) {
      const tbody = document.getElementById('tasksBody');
      if (!tasks || tasks.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" class="text-center small-muted">Nenhuma tarefa cadastrada.</td></tr>`;
        return;
      }
      tbody.innerHTML = tasks.map(t => {
        const doneClass = t.is_done == 1 ? 'task-done' : '';
        const btnToggleIcon = t.is_done == 1 ? '<i class="fa fa-rotate-left"></i> Desmarcar' : '<i class="fa fa-check"></i> Concluir';
        const badge = t.is_done == 1 ? '<span class="badge bg-success">Concluída</span>' : '<span class="badge bg-secondary">Pendente</span>';
        const created = new Date(t.created_at).toLocaleString();
        return `<tr data-id="${t.id}">
          <td class="${doneClass}">${escapeHtml(t.title)} ${badge}</td>
          <td class="${doneClass}">${escapeHtml(t.description || '')}</td>
          <td class="small-muted">${created}</td>
          <td>
            <div class="btn-group" role="group" aria-label="">
              <button class="btn btn-sm btn-outline-success" onclick="toggle(${t.id}, ${t.is_done})" title="Marcar/Desmarcar">${btnToggleIcon}</button>
              <button class="btn btn-sm btn-outline-danger" onclick="del(${t.id})" title="Excluir"><i class="fa fa-trash"></i> Excluir</button>
            </div>
          </td>
        </tr>`;
      }).join('');
    }

    function escapeHtml(text) {
      if (!text) return '';
      return text.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#039;');
    }

    // ações
    async function loadTasks() {
      const res = await api('list');
      if (res.success) renderTasks(res.tasks);
      else showAlert('Erro ao carregar tarefas: ' + (res.message || ''), 'danger');
    }

    async function toggle(id, is_done) {
      // toggle: envia novo estado oposto
      const newState = is_done == 1 ? 0 : 1;
      const res = await api('toggle', { id, is_done: newState });
      if (res.success) {
        showAlert('Status atualizado.', 'success');
        loadTasks();
      } else showAlert('Erro: ' + (res.message || ''), 'danger');
    }

    async function del(id) {
      if (!confirm('Excluir esta tarefa?')) return;
      const res = await api('delete', { id });
      if (res.success) {
        showAlert('Tarefa excluída.', 'success');
        loadTasks();
      } else showAlert('Erro: ' + (res.message || ''), 'danger');
    }

    // submissão do form
    document.getElementById('taskForm').addEventListener('submit', async function(e){
      e.preventDefault();
      const title = document.getElementById('title').value.trim();
      const description = document.getElementById('description').value.trim();
      if (!title) { showAlert('Preencha o título.', 'warning'); return; }
      const res = await api('create', { title, description });
      if (res.success) {
        document.getElementById('taskForm').reset();
        showAlert('Tarefa criada.', 'success');
        loadTasks();
      } else {
        showAlert('Erro: ' + (res.message || ''), 'danger');
      }
    });

    // inicial
    window.addEventListener('DOMContentLoaded', () => {
      loadTasks();
    });
  </script>
</body>
</html>
