<?php
require_once __DIR__ . '/includes/helpers.php';

$results = [];
$status = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'clear') {
    $results = [];
    $status = 'Results cleared.';
  }

  if ($action === 'search') {
    $q = trim($_POST['q'] ?? '');
    $results = search_all($q);
    $status = ($q === '')
      ? 'Search run (empty query).'
      : 'Search run for: ' . htmlspecialchars($q);
  }

  if ($action === 'insert') {
    $site_name = trim($_POST['site_name'] ?? '');
    $url = trim($_POST['url'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $comment = trim($_POST['comment'] ?? '');

    insert_entry($site_name, $url, $email, $username, $password, $comment);
    $status = 'Inserted 1 entry.';
    $results = search_all($site_name);
  }

  if ($action === 'update') {
    $match_field = $_POST['match_field'] ?? 'site_name';
    $match_value = trim($_POST['match_value'] ?? '');
    $update_field = $_POST['update_field'] ?? 'url';
    $update_value = trim($_POST['update_value'] ?? '');

    $n = update_by_pattern($match_field, $match_value, $update_field, $update_value);
    $status = "Updated {$n} row(s).";
    $results = search_all($match_value);
  }

  if ($action === 'delete') {
    $match_field = $_POST['match_field'] ?? 'site_name';
    $match_value = trim($_POST['match_value'] ?? '');

    $n = delete_by_pattern($match_field, $match_value);
    $status = "Deleted {$n} row(s).";
    $results = []; // keep empty after delete
  }
}

function render_table(array $rows): void
{
  // Requirement: always wrap results (even failed searches) in an HTML table
  $headers = [
    'site_name' => 'Site/App',
    'url' => 'URL',
    'email' => 'Email',
    'username' => 'Username',
    'decrypted_password' => 'Password (decrypted)',
    'comment' => 'Comment',
    'created_at' => 'Created',
  ];

  echo '<table>';
  echo '<thead><tr>';
  foreach ($headers as $key => $label) {
    echo '<th>' . htmlspecialchars($label) . '</th>';
  }
  echo '</tr></thead><tbody>';

  if (count($rows) === 0) {
    echo '<tr><td colspan="' . count($headers) . '">No results found.</td></tr>';
  } else {
    foreach ($rows as $r) {
      echo '<tr>';
      foreach ($headers as $key => $_label) {
        $val = $r[$key] ?? '';
        echo '<td>' . htmlspecialchars((string)$val) . '</td>';
      }
      echo '</tr>';
    }
  }

  echo '</tbody></table>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>Student Passwords</title>
<link rel="stylesheet" href="./css/style.css">
</head>
<body>
  <main class="container">
    <h1>Student Passwords</h1>

    <?php if ($status !== ''): ?>
      <p class="status"><?php echo htmlspecialchars($status); ?></p>
    <?php endif; ?>

    <section class="card">
      <h2>Search</h2>
      <form method="POST">
        <input type="hidden" name="action" value="search" />
        <label>
          Query (searches all fields)
          <input name="q" type="text" />
        </label>
        <button type="submit">Search</button>
      </form>

      <form method="POST" class="inline">
        <input type="hidden" name="action" value="clear" />
        <button type="submit">Clear results</button>
      </form>
    </section>

    <section class="card">
      <h2>Insert</h2>
      <form method="POST">
        <input type="hidden" name="action" value="insert" />

        <label>Site/App Name <input name="site_name" type="text" required /></label>
        <label>URL <input name="url" type="text" required /></label>
        <label>Email <input name="email" type="email" required /></label>
        <label>Username <input name="username" type="text" required /></label>
        <label>Password <input name="password" type="text" required /></label>

        <label>
          Comment
          <textarea name="comment" rows="4"></textarea>
        </label>

        <button type="submit">Insert</button>
      </form>
    </section>

    <section class="card">
      <h2>Update (pattern match)</h2>
      <form method="POST">
        <input type="hidden" name="action" value="update" />

        <label>
          Match field
          <select name="match_field">
            <option value="site_name">site_name</option>
            <option value="url">url</option>
            <option value="email">email</option>
            <option value="username">username</option>
            <option value="password">password (decrypted)</option>
            <option value="comment">comment</option>
          </select>
        </label>

        <label>Match value <input name="match_value" type="text" required /></label>

        <label>
          Update field
          <select name="update_field">
            <option value="url">url</option>
            <option value="site_name">site_name</option>
            <option value="email">email</option>
            <option value="username">username</option>
            <option value="password">password</option>
            <option value="comment">comment</option>
          </select>
        </label>

        <label>New value <input name="update_value" type="text" required /></label>

        <button type="submit">Update</button>
      </form>
    </section>

    <section class="card">
      <h2>Delete (pattern match)</h2>
      <form method="POST">
        <input type="hidden" name="action" value="delete" />

        <label>
          Match field
          <select name="match_field">
            <option value="site_name">site_name</option>
            <option value="url">url</option>
            <option value="email">email</option>
            <option value="username">username</option>
            <option value="password">password (decrypted)</option>
            <option value="comment">comment</option>
          </select>
        </label>

        <label>Match value <input name="match_value" type="text" required /></label>

        <button type="submit">Delete</button>
      </form>
    </section>

    <section class="card">
      <h2>Results</h2>
      <?php render_table($results); ?>
    </section>
  </main>
</body>
</html>
