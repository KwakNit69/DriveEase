<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $availableCount
 * @var mixed $categories
 * @var mixed $category
 * @var mixed $categoryId
 * @var mixed $dateError
 * @var mixed $endDate
 * @var mixed $imageUrl
 * @var mixed $maintenanceCount
 * @var mixed $rentedCount
 * @var mixed $reservedCount
 * @var mixed $search
 * @var mixed $startDate
 * @var mixed $status
 * @var mixed $statusOption
 * @var mixed $totalVehicles
 * @var mixed $unavailableCount
 * @var mixed $validStatuses
 * @var mixed $vehicle
 * @var mixed $vehicles
 */
require_once __DIR__ . "/../../includes/vehicle-view-helpers.php";
?>
<main class="main">


    <!-- =================================================
         HEADER
    ================================================== -->

    <div class="page-header">


        <div>

            <h1>
                Vehicle Availability
            </h1>

            <p>
                Check fleet availability for a selected rental period.
            </p>

        </div>


        <a
            href="vehicles.php"
            class="btn btn-secondary"
        >
            ← Vehicle Management
        </a>


    </div>


    <!-- =================================================
         SUMMARY
    ================================================== -->

    <div class="summary-grid">


        <div class="summary-card summary-available">

            <div class="summary-label">
                Available
            </div>

            <div class="summary-value">
                <?= $availableCount ?>
            </div>

        </div>


        <div class="summary-card summary-reserved">

            <div class="summary-label">
                Reserved
            </div>

            <div class="summary-value">
                <?= $reservedCount ?>
            </div>

        </div>


        <div class="summary-card summary-rented">

            <div class="summary-label">
                Rented
            </div>

            <div class="summary-value">
                <?= $rentedCount ?>
            </div>

        </div>


        <div class="summary-card summary-maintenance">

            <div class="summary-label">
                Maintenance
            </div>

            <div class="summary-value">
                <?= $maintenanceCount ?>
            </div>

        </div>


        <div class="summary-card summary-unavailable">

            <div class="summary-label">
                Unavailable
            </div>

            <div class="summary-value">
                <?= $unavailableCount ?>
            </div>

        </div>


    </div>


    <!-- =================================================
         FILTER
    ================================================== -->

    <div class="filter-card">


        <h2>
            Check Availability
        </h2>


        <form
            method="GET"
        >


            <div class="filter-grid">


                <!-- SEARCH -->

                <div class="form-group">

                    <label>
                        Search Vehicle
                    </label>

                    <input
                        type="text"
                        name="search"
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Vehicle, plate, brand..."
                    >

                </div>


                <!-- CATEGORY -->

                <div class="form-group">

                    <label>
                        Category
                    </label>


                    <select
                        name="category_id"
                    >

                        <option value="">
                            All Categories
                        </option>


                        <?php foreach ($categories as $category): ?>


                            <option
                                value="<?= (int) $category["category_id"] ?>"
                                <?= (string) $categoryId === (string) $category["category_id"]
                                  ? "selected"
                                  : "" ?>
                            >

                                <?= htmlspecialchars($category["category_name"]) ?>

                            </option>


                        <?php endforeach; ?>


                    </select>

                </div>


                <!-- STATUS -->

                <div class="form-group">

                    <label>
                        Vehicle Status
                    </label>


                    <select
                        name="status"
                    >

                        <option value="">
                            All Status
                        </option>


                        <?php foreach ($validStatuses as $statusOption): ?>


                            <option
                                value="<?= htmlspecialchars($statusOption) ?>"
                                <?= $status === $statusOption ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($statusOption) ?>

                            </option>


                        <?php endforeach; ?>


                    </select>

                </div>


                <!-- START DATE -->

                <div class="form-group">

                    <label>
                        Pickup Date
                    </label>


                    <input
                        type="date"
                        name="start_date"
                        value="<?= htmlspecialchars($startDate) ?>"
                        required
                    >

                </div>


                <!-- END DATE -->

                <div class="form-group">

                    <label>
                        Return Date
                    </label>


                    <input
                        type="date"
                        name="end_date"
                        value="<?= htmlspecialchars($endDate) ?>"
                        required
                    >

                </div>


                <!-- BUTTON -->

                <div>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        Check
                    </button>

                </div>


            </div>


        </form>


        <?php if ($dateError !== ""): ?>


            <div class="date-error">

                <?= htmlspecialchars($dateError) ?>

            </div>


        <?php else: ?>


            <div class="date-info">

                Checking availability from

                <strong>
                    <?= date("F d, Y", strtotime($startDate)) ?>
                </strong>

                to

                <strong>
                    <?= date("F d, Y", strtotime($endDate)) ?>
                </strong>

            </div>


        <?php endif; ?>


    </div>


    <!-- =================================================
         VEHICLE TABLE
    ================================================== -->

    <div class="table-card">


        <div class="table-header">


            <h2>
                Fleet Availability
            </h2>


            <span>

                <?= $totalVehicles ?>

                vehicle<?= $totalVehicles === 1 ? "" : "s" ?>

            </span>


        </div>


        <?php if (!empty($vehicles)): ?>


            <div class="table-wrapper">


                <table>


                    <thead>


                        <tr>

                            <th>
                                Vehicle
                            </th>

                            <th>
                                Plate
                            </th>

                            <th>
                                Category
                            </th>

                            <th>
                                Vehicle Status
                            </th>

                            <th>
                                Rental Rate
                            </th>

                            <th>
                                Availability
                            </th>

                            <th>
                                Action
                            </th>

                        </tr>


                    </thead>


                    <tbody>


                        <?php foreach ($vehicles as $vehicle): ?>


                            <?php $imageUrl = vehicleImageUrl($vehicle["image_path"]); ?>


                            <tr>


                                <!-- VEHICLE -->

                                <td>


                                    <div class="vehicle-info">


                                        <?php if ($imageUrl !== ""): ?>


                                            <img
                                                src="<?= htmlspecialchars($imageUrl) ?>"
                                                alt="<?= htmlspecialchars(
                                                  $vehicle["vehicle_name"],
                                                ) ?>"
                                                class="vehicle-image"
                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                            >


                                            <div
                                                class="no-image"
                                                style="display:none;"
                                            >
                                                No Image
                                            </div>


                                        <?php else: ?>


                                            <div class="no-image">

                                                No Image

                                            </div>


                                        <?php endif; ?>


                                        <div>


                                            <div class="vehicle-name">

                                                <?= htmlspecialchars($vehicle["vehicle_name"]) ?>

                                            </div>


                                            <div class="vehicle-subtitle">

                                                <?= htmlspecialchars($vehicle["brand"] ?? "") ?>

                                                <?php if (!empty($vehicle["brand"])): ?>

                                                    •

                                                <?php endif; ?>


                                                <?= htmlspecialchars($vehicle["model"] ?? "") ?>


                                                <?php if (!empty($vehicle["year"])): ?>

                                                    •

                                                    <?= (int) $vehicle["year"] ?>

                                                <?php endif; ?>


                                            </div>


                                        </div>


                                    </div>


                                </td>


                                <!-- PLATE -->

                                <td>

                                    <span class="plate">

                                        <?= htmlspecialchars($vehicle["plate_number"]) ?>

                                    </span>

                                </td>


                                <!-- CATEGORY -->

                                <td>

                                    <?= htmlspecialchars(
                                      $vehicle["category_name"] ?? "Uncategorized",
                                    ) ?>

                                </td>


                                <!-- VEHICLE STATUS -->

                                <td>


                                    <span
                                        class="status <?= getStatusClass($vehicle["status"]) ?>"
                                    >

                                        <?= htmlspecialchars($vehicle["status"]) ?>

                                    </span>


                                </td>


                                <!-- RATE -->

                                <td>

                                    <strong>

                                        ₱<?= number_format((float) $vehicle["daily_rate"], 2) ?>

                                        / day

                                    </strong>

                                </td>


                                <!-- AVAILABILITY -->

                                <td>


                                    <span
                                        class="availability <?= htmlspecialchars(
                                          $vehicle["availability_class"],
                                        ) ?>"
                                    >

                                        <?= htmlspecialchars($vehicle["availability"]) ?>

                                    </span>


                                    <?php if ($vehicle["reservation"]): ?>


                                        <div class="reservation-info">


                                            Reserved:

                                            <strong>

                                                <?= date(
                                                  "M d, Y",
                                                  strtotime($vehicle["reservation"]["pickup_date"]),
                                                ) ?>

                                                -

                                                <?= date(
                                                  "M d, Y",
                                                  strtotime(
                                                    $vehicle["reservation"]["dropoff_date"],
                                                  ),
                                                ) ?>

                                            </strong>


                                            <br>


                                            <?= htmlspecialchars(
                                              trim(
                                                $vehicle["reservation"]["first_name"] .
                                                  " " .
                                                  $vehicle["reservation"]["last_name"],
                                              ),
                                            ) ?>


                                        </div>


                                    <?php endif; ?>


                                </td>


                                <!-- ACTION -->

                                <td>


                                    <div class="actions">


                                        <a
                                            href="vehicle-details.php?id=<?= (int) $vehicle[
                                              "vehicle_id"
                                            ] ?>"
                                            class="action-btn action-view"
                                        >
                                            View
                                        </a>


                                        <a
                                            href="edit-vehicle.php?id=<?= (int) $vehicle[
                                              "vehicle_id"
                                            ] ?>"
                                            class="action-btn action-edit"
                                        >
                                            Edit
                                        </a>


                                    </div>


                                </td>


                            </tr>


                        <?php endforeach; ?>


                    </tbody>


                </table>


            </div>


        <?php else: ?>


            <div class="empty-state">


                <h3>
                    No Vehicles Found
                </h3>


                <p>
                    No vehicles match your current filters.
                </p>


            </div>


        <?php endif; ?>


    </div>


</main>

