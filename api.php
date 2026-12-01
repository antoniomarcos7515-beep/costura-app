<?php
// Valores padrão do XAMPP/Laragon (uso local). Na hospedagem, troque pelos dados do cPanel.
$DB_HOST = 'localhost';
$DB_NAME = 'confeccao';   // se não existir, o script tenta criar
$DB_USER = 'root';
$DB_PASS = '';

// Conecta; se o banco não existir, tenta criá-lo (em hospedagem compartilhada o
// usuário às vezes não tem permissão: nesse caso crie o banco vazio no cPanel).
function conectar($host, $name, $user, $pass) {
  $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
  try {
    return new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, $opt);
  } catch (PDOException $e) {
    if ((int)$e->getCode() !== 1049) throw $e;            // 1049 = banco inexistente
    $tmp = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, $opt);
    $tmp->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
    return new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, $opt);
  }
}

function criarTabelas($pdo) {
  $q = [
    "CREATE TABLE IF NOT EXISTS config (chave VARCHAR(40) PRIMARY KEY, valor MEDIUMTEXT NOT NULL)",
    "CREATE TABLE IF NOT EXISTS produtos (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(120) NOT NULL, preco DECIMAL(10,2) NOT NULL DEFAULT 0)",
    "CREATE TABLE IF NOT EXISTS pedidos (n INT PRIMARY KEY, cliente VARCHAR(150) NOT NULL, wa VARCHAR(30) NULL,
      desc_tipo CHAR(2) NOT NULL DEFAULT 'R$', desc_valor DECIMAL(10,2) NOT NULL DEFAULT 0, entrada DECIMAL(10,2) NOT NULL DEFAULT 0,
      pct INT NOT NULL DEFAULT 50, ent_paga TINYINT(1) NOT NULL DEFAULT 0, paid TINYINT(1) NOT NULL DEFAULT 0,
      prazo DATE NULL, obs TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Novo', data DATE NULL)",
    "CREATE TABLE IF NOT EXISTS pedido_itens (id INT AUTO_INCREMENT PRIMARY KEY, pedido_n INT NOT NULL, descricao VARCHAR(150) NOT NULL,
      qtd INT NOT NULL DEFAULT 1, preco DECIMAL(10,2) NOT NULL DEFAULT 0, FOREIGN KEY (pedido_n) REFERENCES pedidos(n) ON DELETE CASCADE)",
  ];
  $q[] = "CREATE TABLE IF NOT EXISTS despesas (id INT AUTO_INCREMENT PRIMARY KEY, descricao VARCHAR(150) NOT NULL,
      categoria VARCHAR(40) NOT NULL DEFAULT 'Outros', valor DECIMAL(10,2) NOT NULL DEFAULT 0, data DATE NULL)";
  foreach ($q as $sql) $pdo->exec($sql . " ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

header('Content-Type: application/json; charset=utf-8');
try {
  $pdo = conectar($DB_HOST, $DB_NAME, $DB_USER, $DB_PASS);
  criarTabelas($pdo);   // cria as tabelas sozinho se ainda não existirem

  if ($_SERVER['REQUEST_METHOD'] === 'GET') {            // CARREGAR
    $cfg = $pdo->query("SELECT valor FROM config WHERE chave='cfg'")->fetchColumn();
    $prods = $pdo->query("SELECT nome, preco+0 AS preco FROM produtos ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($prods as &$p) $p['preco'] = (float)$p['preco'];
    $desps = array_map(fn($r) => ['desc' => $r['descricao'], 'cat' => $r['categoria'], 'valor' => (float)$r['valor'], 'data' => $r['data']],
      $pdo->query("SELECT descricao, categoria, valor+0 AS valor, data FROM despesas ORDER BY data, id")->fetchAll(PDO::FETCH_ASSOC));
    $orders = [];
    $itStmt = $pdo->prepare("SELECT descricao, qtd, preco FROM pedido_itens WHERE pedido_n=? ORDER BY id");
    foreach ($pdo->query("SELECT * FROM pedidos ORDER BY n") as $r) {
      $itStmt->execute([$r['n']]);
      $items = array_map(fn($i) => ['d' => $i['descricao'], 'q' => (int)$i['qtd'], 'p' => (float)$i['preco']], $itStmt->fetchAll(PDO::FETCH_ASSOC));
      $orders[] = ['n' => (int)$r['n'], 'cliente' => $r['cliente'], 'wa' => $r['wa'] ?? '', 'items' => $items,
        'entrada' => (float)$r['entrada'], 'pct' => (int)$r['pct'], 'entPago' => (bool)$r['ent_paga'],
        'desc' => ['t' => $r['desc_tipo'], 'v' => (float)$r['desc_valor']], 'prazo' => $r['prazo'] ?? '',
        'obs' => $r['obs'] ?? '', 'status' => $r['status'], 'paid' => (bool)$r['paid'], 'data' => $r['data']];
    }
    echo json_encode(['cfg' => $cfg ? json_decode($cfg, true) : null, 'prods' => $prods, 'orders' => $orders, 'desps' => $desps,
      'vazio' => !$cfg && !$prods && !$orders && !$desps]);
    exit;
  }

  // SALVAR (substitui tudo numa transação: ou grava tudo, ou nada)
  $d = json_decode(file_get_contents('php://input'), true);
  if (!is_array($d)) throw new Exception('JSON inválido');
  $pdo->beginTransaction();
  $pdo->prepare("REPLACE INTO config (chave, valor) VALUES ('cfg', ?)")->execute([json_encode($d['cfg'] ?? new stdClass, JSON_UNESCAPED_UNICODE)]);
  $pdo->exec("DELETE FROM pedido_itens"); $pdo->exec("DELETE FROM pedidos"); $pdo->exec("DELETE FROM produtos"); $pdo->exec("DELETE FROM despesas");
  $ip = $pdo->prepare("INSERT INTO produtos (nome, preco) VALUES (?, ?)");
  foreach ($d['prods'] ?? [] as $p) $ip->execute([$p['nome'], $p['preco']]);
  $po = $pdo->prepare("INSERT INTO pedidos (n, cliente, wa, desc_tipo, desc_valor, entrada, pct, ent_paga, paid, prazo, obs, status, data) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
  $pi = $pdo->prepare("INSERT INTO pedido_itens (pedido_n, descricao, qtd, preco) VALUES (?,?,?,?)");
  foreach ($d['orders'] ?? [] as $o) {
    $po->execute([$o['n'], $o['cliente'], $o['wa'] ?? null, $o['desc']['t'] ?? 'R$', $o['desc']['v'] ?? 0, $o['entrada'] ?? 0,
      $o['pct'] ?? 50, ($o['entPago'] ?? true) ? 1 : 0, !empty($o['paid']) ? 1 : 0, ($o['prazo'] ?? '') ?: null,
      $o['obs'] ?? null, $o['status'] ?? 'Novo', ($o['data'] ?? '') ?: null]);
    foreach ($o['items'] as $i) $pi->execute([$o['n'], $i['d'], $i['q'], $i['p']]);
  }
  $id = $pdo->prepare("INSERT INTO despesas (descricao, categoria, valor, data) VALUES (?,?,?,?)");
  foreach ($d['desps'] ?? [] as $x) $id->execute([$x['desc'], $x['cat'] ?? 'Outros', $x['valor'], ($x['data'] ?? '') ?: null]);
  $pdo->commit();
  echo json_encode(['ok' => true]);
} catch (Throwable $e) {
  if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  echo json_encode(['erro' => $e->getMessage()]);
}
