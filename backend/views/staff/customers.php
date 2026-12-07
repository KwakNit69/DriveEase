<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $activeCustomers
 * @var mixed $customer
 * @var mixed $customers
 * @var mixed $inactiveCustomers
 * @var mixed $search
 * @var mixed $status
 * @var mixed $totalCustomers
 */
?>
<main class="main">

        <div class="page-header">

            <div>
                <h1>Customer Management</h1>
                <p>Manage registered DriveEase customers.</p>
            </div>

        </div>


        <?php
        $totalCustomers = count($customers);

        $activeCustomers = 0;
        $inactiveCustomers = 0;

        foreach ($customers as $customer) {
          if ($customer["customer_status"] === "Active") {
            $activeCustomers++;
          } else {
            $inactiveCustomers++;
          }
        }
        ?>

        <div class="stats">

            <div class="stat-card">
                <div class="label">Total Customers</div>
                <div class="number blue">
                    <?= $totalCustomers ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="label">Active Customers</div>
                <div class="number green">
                    <?= $activeCustomers ?>
                </div>
            </div>

            <div class="stat-card">
                <div class="label">Inactive Customers</div>
                <div class="number red">
                    <?= $inactiveCustomers ?>
                </div>
            </div>

        </div>


        <!-- FILTER -->

        <div class="filter-card">

            <form method="GET" class="filter-form">

                <div class="search-box">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search name, email, phone, or driver's license..."
                        value="<?= htmlspecialchars($search) ?>"
                    >

                </div>

                <select name="status">

                    <option value="">All Status</option>

                    <option
                        value="Active"
                        <?= $status === "Active" ? "selected" : "" ?>
                    >
                        Active
                    </option>

                    <option
                        value="Inactive"
                        <?= $status === "Inactive" ? "selected" : "" ?>
                    >
                        Inactive
                    </option>

                </select>

                <button type="submit" class="btn btn-primary">
                    Search
                </button>

                <a href="customers.php" class="btn btn-secondary">
                    Reset
                </a>

            </form>

        </div>


        <!-- CUSTOMER TABLE -->

        <div class="table-card">

            <div class="table-header">
                <h3>Customer List</h3>
            </div>

            <div class="table-wrapper">

                <?php if (count($customers) > 0): ?>

                    <table>

                        <thead>

                            <tr>
                                <th>ID</th>
                                <th>Customer</th>
                                <th>Phone</th>
                                <th>Driver's License</th>
                                <th>License Expiry</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($customers as $customer): ?>

                            <tr>

                                <td>
                                    #<?= (int) $customer["customer_id"] ?>
                                </td>

                                <td>

                                    <div class="customer-name">
                                        <?= htmlspecialchars(
                                          $customer["first_name"] . " " . $customer["last_name"],
                                        ) ?>
                                    </div>

                                    <div class="customer-email">
                                        <?= htmlspecialchars($customer["email"]) ?>
                                    </div>

                                </td>

                                <td>
                                    <?= htmlspecialchars($customer["phone"] ?? "—") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($customer["driver_license_no"] ?? "—") ?>
                                </td>

                                <td>

                                    <?php if (!empty($customer["license_expiry"])): ?>

                                        <?= date(
                                          "M d, Y",
                                          strtotime($customer["license_expiry"]),
                                        ) ?>

                                    <?php else: ?>

                                        —

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($customer["customer_status"] === "Active"): ?>

                                        <span class="status status-active">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="status status-inactive">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="action-buttons">

                                        <a
                                            href="customer-details.php?id=<?= (int) $customer[
                                              "customer_id"
                                            ] ?>"
                                            class="btn btn-view"
                                        >
                                            View
                                        </a>

                                        <a
                                            href="edit-customer.php?id=<?= (int) $customer[
                                              "customer_id"
                                            ] ?>"
                                            class="btn btn-edit"
                                        >
                                            Edit
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty">

                        <h3>No customers found</h3>

                        <p>
                            No customer records match your search.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </main>

