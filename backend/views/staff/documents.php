<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $d
 * @var mixed $documents
 * @var mixed $s
 * @var mixed $search
 * @var mixed $stats
 * @var mixed $status
 * @var mixed $t
 * @var mixed $type
 * @var mixed $types
 */
?>
<main class="main">
  <div class="page-header">
    <div>
      <h1>Digital Documents</h1>
      <p>Review customer and reservation documents.</p>
    </div><a class="btn btn-primary" href="upload-document.php"><span class="de-icon de-icon-upload" aria-hidden="true"></span> Upload Document</a>
  </div>
  <div class="stats-grid compact-stats">
    <div class="stat-card">
      <div class="stat-icon orange"><span class="de-icon de-icon-clock" aria-hidden="true"></span></div>
      <div><span>Pending</span><strong><?= $stats["Pending"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green"><span class="de-icon de-icon-file-check" aria-hidden="true"></span></div>
      <div><span>Approved</span><strong><?= $stats["Approved"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple"><span class="de-icon de-icon-document" aria-hidden="true"></span></div>
      <div><span>Rejected</span><strong><?= $stats["Rejected"] ?></strong></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue"><span class="de-icon de-icon-clock" aria-hidden="true"></span></div>
      <div><span>Expired</span><strong><?= $stats["Expired"] ?></strong></div>
    </div>
  </div>
  <div class="filter-card">
    <form method="get" class="filter-form"><input class="input" name="search" value="<?= admin_h(
                                                                                        $search,
                                                                                      ) ?>" placeholder="Search customer or document..."><select class="input" name="document_type">
        <option value="">All Types</option><?php foreach (
                                              $types
                                              as $t
                                            ): ?><option <?= $type === $t ? "selected" : "" ?>><?= admin_h(
                                                      $t,
                                                    ) ?></option><?php endforeach; ?>
      </select><select class="input" name="status">
        <option value="">All Status</option><?php foreach (
                                              array_keys($stats)
                                              as $s
                                            ): ?><option <?= $status === $s
                                                ? "selected"
                                                : "" ?>><?= $s ?></option><?php endforeach; ?>
      </select><button class="btn btn-primary">Filter</button><a class="btn btn-secondary" href="documents.php">Reset</a></form>
  </div>
  <div class="table-card">
    <div class="table-header">
      <h3>Document Records</h3><span><?= count(
                                        $documents,
                                      ) ?> result(s)</span>
    </div>
    <div class="table-wrapper">
      <table>
        <thead>
          <tr>
            <th>Document</th>
            <th>Customer</th>
            <th>Type</th>
            <th>File</th>
            <th>Status</th>
            <th>Uploaded</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody><?php foreach (
                  $documents
                  as $d
                ): ?><tr>
              <td><strong><?= admin_h(
                            $d["document_name"],
                          ) ?></strong><small class="muted block"><?= admin_h(
                                          $d["remarks"] ?? "",
                                        ) ?></small></td>
              <td><?= admin_h($d["customer_name"]) ?></td>
              <td><?= admin_h(
                    $d["document_type"],
                  ) ?></td>
              <td><a class="btn btn-view" target="_blank" href="../<?= admin_h(
                                                                      ltrim($d["file_path"], "/"),
                                                                    ) ?>">Open</a></td>
              <td><span class="status <?= admin_status_class($d["status"]) ?>"><?= admin_h(
                                                                                  $d["status"],
                                                                                ) ?></span></td>
              <td><?= admin_date(
                    $d["created_at"],
                  ) ?></td>
              <td>
                <div class="action-buttons"><?php if (
                                              $d["status"] === "Pending"
                                            ): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                          admin_csrf_token(),
                                                                        ) ?>"><input type="hidden" name="document_id" value="<?= (int) $d["document_id"] ?>"><input type="hidden" name="action" value="approve"><button class="btn btn-success">Approve</button></form>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                                        admin_csrf_token(),
                                                                                      ) ?>"><input type="hidden" name="document_id" value="<?= (int) $d["document_id"] ?>"><input type="hidden" name="action" value="reject"><button class="btn btn-danger">Reject</button></form><?php endif; ?><form method="post"><input type="hidden" name="csrf_token" value="<?= admin_h(
                                                                                                                                                                                                admin_csrf_token(),
                                                                                                                                                                                              ) ?>"><input type="hidden" name="document_id" value="<?= (int) $d["document_id"] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-secondary" data-confirm="Delete this document permanently?" aria-label="Delete" title="Delete"><span class="de-icon de-icon-trash" aria-hidden="true"></span></button></form>
                </div>
              </td>
            </tr><?php endforeach; ?></tbody>
      </table><?php if (
                !$documents
              ): ?><div class="empty-state">
          <div class="empty-icon"><span class="de-icon de-icon-document" aria-hidden="true"></span></div>
          <p>No documents found.</p>
        </div><?php endif; ?>
    </div>
  </div>
</main>