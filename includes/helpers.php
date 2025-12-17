<?php
// php/helpers.php
require_once __DIR__ . '/config.php';

function db_connect(): mysqli
{
  global $DB_HOST, $DB_USER, $DB_PASS, $DB_NAME;

  $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
  if ($conn->connect_error) {
    die('DB connection failed: ' . $conn->connect_error);
  }

  $conn->set_charset('utf8mb4');
  return $conn;
}

function fetch_results(mysqli_stmt $stmt): array
{
  $stmt->execute();
  $res = $stmt->get_result();
  if (!$res) return [];
  return $res->fetch_all(MYSQLI_ASSOC);
}

function base_select_sql(): string
{
  // Unified “view” of your data (used for display + search filtering)
  return "
    SELECT
      e.entry_id,
      u.first_name,
      u.last_name,
      u.email,
      u.username,
      w.site_name,
      w.url,
      CAST(AES_DECRYPT(e.password, ?) AS CHAR(255)) AS decrypted_password,
      e.comment,
      e.created_at
    FROM entries e
    JOIN users u ON e.user_id = u.user_id
    JOIN websites w ON e.website_id = w.website_id
  ";
}

function search_all(string $q): array
{
  global $AES_KEY;
  $conn = db_connect();

  $sql = base_select_sql() . "
    WHERE
      w.site_name LIKE ?
      OR w.url LIKE ?
      OR u.first_name LIKE ?
      OR u.last_name LIKE ?
      OR u.email LIKE ?
      OR u.username LIKE ?
      OR e.comment LIKE ?
      OR CAST(AES_DECRYPT(e.password, ?) AS CHAR(255)) LIKE ?
    ORDER BY e.entry_id DESC
  ";

  $like = '%' . $q . '%';

  $stmt = $conn->prepare($sql);
  $stmt->bind_param(
    'ssssssssss',
    $AES_KEY,
    $like, $like, $like, $like, $like, $like, $like,
    $AES_KEY,
    $like
  );

  $rows = fetch_results($stmt);
  $stmt->close();
  $conn->close();
  return $rows;
}

function insert_entry(
  string $site_name,
  string $url,
  string $email,
  string $username,
  string $password_plain,
  string $comment
): void {
  global $AES_KEY;
  $conn = db_connect();
  $conn->begin_transaction();

  try {
    // 1) website: upsert-ish via SELECT then INSERT
    $website_id = null;
    $stmt = $conn->prepare("SELECT website_id FROM websites WHERE site_name = ? AND url = ? LIMIT 1");
    $stmt->bind_param('ss', $site_name, $url);
    $rows = fetch_results($stmt);
    $stmt->close();

    if (count($rows) > 0) {
      $website_id = (int)$rows[0]['website_id'];
    } else {
      $stmt = $conn->prepare("INSERT INTO websites (site_name, url) VALUES (?, ?)");
      $stmt->bind_param('ss', $site_name, $url);
      $stmt->execute();
      $website_id = (int)$conn->insert_id;
      $stmt->close();
    }

    // 2) user: use email+username as identity (first/last optional in A3, keep empty)
    $user_id = null;
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND username = ? LIMIT 1");
    $stmt->bind_param('ss', $email, $username);
    $rows = fetch_results($stmt);
    $stmt->close();

    if (count($rows) > 0) {
      $user_id = (int)$rows[0]['user_id'];
    } else {
      $empty = '';
      $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, username, email) VALUES (?, ?, ?, ?)");
      $stmt->bind_param('ssss', $empty, $empty, $username, $email);
      $stmt->execute();
      $user_id = (int)$conn->insert_id;
      $stmt->close();
    }

    // 3) entry
    $stmt = $conn->prepare("
      INSERT INTO entries (user_id, website_id, password, comment)
      VALUES (?, ?, AES_ENCRYPT(?, ?), ?)
    ");
    $stmt->bind_param('iisss', $user_id, $website_id, $password_plain, $AES_KEY, $comment);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
  } catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    throw $e;
  }

  $conn->close();
}

function match_expr(string $field): array
{
  // Returns [sqlExpression, needsAesKeyBoolean]
  // Field names are from your HTML select.
  return match ($field) {
    'site_name' => ['w.site_name', false],
    'url' => ['w.url', false],
    'email' => ['u.email', false],
    'username' => ['u.username', false],
    'first_name' => ['u.first_name', false],
    'last_name' => ['u.last_name', false],
    'comment' => ['e.comment', false],
    'password' => ["CAST(AES_DECRYPT(e.password, ?) AS CHAR(255))", true],
    default => ['w.site_name', false],
  };
}

function entry_ids_by_match(string $match_field, string $match_value): array
{
  global $AES_KEY;
  $conn = db_connect();

  [$expr, $needsKey] = match_expr($match_field);
  $sql = "
    SELECT e.entry_id
    FROM entries e
    JOIN users u ON e.user_id = u.user_id
    JOIN websites w ON e.website_id = w.website_id
    WHERE $expr LIKE ?
  ";

  $like = '%' . $match_value . '%';

  if ($needsKey) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $AES_KEY, $like);
  } else {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $like);
  }

  $rows = fetch_results($stmt);
  $stmt->close();
  $conn->close();

  return array_map(fn($r) => (int)$r['entry_id'], $rows);
}

function update_by_pattern(string $match_field, string $match_value, string $update_field, string $update_value): int
{
  global $AES_KEY;
  $conn = db_connect();

  $ids = entry_ids_by_match($match_field, $match_value);
  if (count($ids) === 0) return 0;

  $in = implode(',', array_fill(0, count($ids), '?'));
  $types = str_repeat('i', count($ids));

  // Decide which table/column gets updated
  if (in_array($update_field, ['comment', 'password'], true)) {
    if ($update_field === 'password') {
      $sql = "UPDATE entries SET password = AES_ENCRYPT(?, ?) WHERE entry_id IN ($in)";
      $stmt = $conn->prepare($sql);
      $bindTypes = 'ss' . $types;
      $stmt->bind_param($bindTypes, $update_value, $AES_KEY, ...$ids);
    } else {
      $sql = "UPDATE entries SET comment = ? WHERE entry_id IN ($in)";
      $stmt = $conn->prepare($sql);
      $bindTypes = 's' . $types;
      $stmt->bind_param($bindTypes, $update_value, ...$ids);
    }
  } elseif (in_array($update_field, ['site_name', 'url'], true)) {
    // Update websites tied to matching entries
    $sql = "
      UPDATE websites w
      JOIN entries e ON e.website_id = w.website_id
      SET w.$update_field = ?
      WHERE e.entry_id IN ($in)
    ";
    $stmt = $conn->prepare($sql);
    $bindTypes = 's' . $types;
    $stmt->bind_param($bindTypes, $update_value, ...$ids);
  } else {
    // user fields
    $allowed = ['email', 'username', 'first_name', 'last_name'];
    if (!in_array($update_field, $allowed, true)) return 0;

    $sql = "
      UPDATE users u
      JOIN entries e ON e.user_id = u.user_id
      SET u.$update_field = ?
      WHERE e.entry_id IN ($in)
    ";
    $stmt = $conn->prepare($sql);
    $bindTypes = 's' . $types;
    $stmt->bind_param($bindTypes, $update_value, ...$ids);
  }

  $stmt->execute();
  $affected = $stmt->affected_rows;
  $stmt->close();
  $conn->close();

  return $affected;
}

function delete_by_pattern(string $match_field, string $match_value): int
{
  $conn = db_connect();

  $ids = entry_ids_by_match($match_field, $match_value);
  if (count($ids) === 0) return 0;

  $in = implode(',', array_fill(0, count($ids), '?'));
  $types = str_repeat('i', count($ids));

  $sql = "DELETE FROM entries WHERE entry_id IN ($in)";
  $stmt = $conn->prepare($sql);
  $stmt->bind_param($types, ...$ids);

  $stmt->execute();
  $affected = $stmt->affected_rows;

  $stmt->close();
  $conn->close();

  return $affected;
}
