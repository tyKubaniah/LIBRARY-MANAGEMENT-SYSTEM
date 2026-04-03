<?php
require_once __DIR__ . '/session_guard.php';
require_session(['admin', 'super_admin']);
require __DIR__ . '/config.php';

$selectedTable = trim((string) ($_GET['table'] ?? ''));
$tables = [];
$tableInfo = [];
$tableColumns = [];
$tableRows = [];
$tableRowCount = 0;
$errorMessage = '';

try {
    $rawTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
    foreach ($rawTables as $row) {
        $tableName = trim((string) ($row[0] ?? ''));
        if ($tableName === '') {
            continue;
        }
        $tables[] = $tableName;
    }

    foreach ($tables as $table) {
        $countStmt = $pdo->query("SELECT COUNT(*) FROM `{$table}`");
        $tableInfo[$table] = (int) $countStmt->fetchColumn();
    }

    if ($selectedTable !== '' && in_array($selectedTable, $tables, true)) {
        $describeStmt = $pdo->query("DESCRIBE `{$selectedTable}`");
        $tableColumns = $describeStmt->fetchAll(PDO::FETCH_ASSOC);

        $tableRowCount = (int) $pdo->query("SELECT COUNT(*) FROM `{$selectedTable}`")->fetchColumn();
        $tableRows = $pdo->query("SELECT * FROM `{$selectedTable}` LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($selectedTable !== '') {
        $errorMessage = 'Selected table not found in the database.';
    }
} catch (Throwable $e) {
    $errorMessage = 'Unable to load database tables: ' . htmlspecialchars($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Manager · Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style1.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #0b0b0b; color: #f3f3f3; }
        .db-wrap { max-width: 1320px; margin: 24px auto; padding: 16px; }
        .db-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .db-header h1 { margin: 0; font-size: 1.8rem; color: #fff; }
        .db-header p { margin: 0; color: #d1d1d1; }
        .db-actions { display: flex; flex-wrap: wrap; gap: 10px; }
        .btn-db { background: #d4af37; border: none; color: #111; padding: 10px 16px; border-radius: 10px; cursor: pointer; font-weight: 600; }
        .db-grid { display: grid; grid-template-columns: 320px 1fr; gap: 16px; }
        .db-card { background: #111; border: 1px solid rgba(212,175,55,0.16); border-radius: 14px; padding: 16px; }
        .db-card h2 { margin-top: 0; font-size: 1.15rem; color: #fff; }
        .table-list { list-style: none; margin: 0; padding: 0; max-height: 640px; overflow-y: auto; }
        .table-list li { border-bottom: 1px solid rgba(255,255,255,0.08); }
        .table-list a { display: flex; justify-content: space-between; gap: 12px; padding: 12px 10px; color: #ddd; text-decoration: none; transition: background .2s ease; }
        .table-list a:hover, .table-list a.active { background: rgba(212,175,55,0.12); color: #fff; }
        .table-list span { color: #aaa; font-size: 0.9rem; }
        .db-preview { background: #111; border: 1px solid rgba(212,175,55,0.16); border-radius: 14px; padding: 16px; }
        .db-preview h2 { margin-top: 0; color: #fff; }
        .db-meta { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
        .db-meta .meta-pill { background: rgba(255,255,255,0.05); padding: 8px 12px; border-radius: 999px; color: #d4af37; font-size: 0.9rem; }
        .db-table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 0.9rem; }
        .db-table th, .db-table td { border: 1px solid rgba(255,255,255,0.08); padding: 8px 10px; text-align: left; }
        .db-table th { background: rgba(212,175,55,0.14); color: #fff; position: sticky; top: 0; }
        .db-alert { background: rgba(255, 82, 82, 0.12); color: #ffbaba; border: 1px solid rgba(255,82,82,0.2); padding: 12px 14px; border-radius: 12px; margin-bottom: 16px; }
        .db-footer { margin-top: 16px; color: #aaa; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="db-wrap">
        <div class="db-header">
            <div>
                <h1>Database Manager</h1>
                <p>Inspect tables, review row counts, and browse database contents securely as an admin.</p>
            </div>
            <div class="db-actions">
                <button class="btn-db" onclick="window.location.href='admin dashboard (1).php'">Back to Admin</button>
                <button class="btn-db" onclick="window.location.reload();">Refresh</button>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="db-alert"><?php echo $errorMessage; ?></div>
        <?php endif; ?>

        <div class="db-grid">
            <div class="db-card">
                <h2>Database Tables</h2>
                <p style="color: #bbb; margin-bottom: 12px;">Select any table to inspect its structure and first rows.</p>
                <ul class="table-list">
                    <?php foreach ($tableInfo as $tableName => $count): ?>
                        <li>
                            <a class="<?php echo $tableName === $selectedTable ? 'active' : ''; ?>" href="?table=<?php echo urlencode($tableName); ?>">
                                <span><?php echo htmlspecialchars($tableName); ?></span>
                                <span><?php echo number_format($count); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="db-preview">
                <?php if ($selectedTable === ''): ?>
                    <h2>No table selected</h2>
                    <p>Select a table from the left panel to review its columns and sample rows.</p>
                <?php else: ?>
                    <h2><?php echo htmlspecialchars($selectedTable); ?></h2>
                    <div class="db-meta">
                        <div class="meta-pill">Rows: <?php echo number_format($tableRowCount); ?></div>
                        <div class="meta-pill">Columns: <?php echo count($tableColumns); ?></div>
                        <div class="meta-pill">Preview: <?php echo count($tableRows); ?> rows</div>
                    </div>

                    <?php if (!empty($tableColumns)): ?>
                        <h3>Columns</h3>
                        <table class="db-table">
                            <thead>
                                <tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tableColumns as $col): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($col['Field']); ?></td>
                                        <td><?php echo htmlspecialchars($col['Type']); ?></td>
                                        <td><?php echo htmlspecialchars($col['Null']); ?></td>
                                        <td><?php echo htmlspecialchars($col['Key']); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($col['Default'] ?? '')); ?></td>
                                        <td><?php echo htmlspecialchars($col['Extra']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <?php if (!empty($tableRows)): ?>
                        <h3 style="margin-top: 24px;">Table Preview</h3>
                        <div style="overflow-x:auto;">
                            <table class="db-table">
                                <thead>
                                    <tr>
                                        <?php foreach (array_keys($tableRows[0]) as $columnName): ?>
                                            <th><?php echo htmlspecialchars($columnName); ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tableRows as $row): ?>
                                        <tr>
                                            <?php foreach ($row as $value): ?>
                                                <td><?php echo htmlspecialchars((string) $value); ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($tableRowCount > count($tableRows)): ?>
                            <p class="db-footer">Showing first <?php echo count($tableRows); ?> rows of <?php echo number_format($tableRowCount); ?>.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p>No rows available to preview for this table.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
