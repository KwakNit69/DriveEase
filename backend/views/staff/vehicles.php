<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $categories
 * @var mixed $category
 * @var mixed $categoryId
 * @var mixed $imageUrl
 * @var mixed $search
 * @var mixed $status
 * @var mixed $validStatuses
 * @var mixed $vehicle
 * @var mixed $vehicles
 */
require_once __DIR__ . "/../../includes/vehicle-view-helpers.php";
?>
<main class="main">


    <div class="page-header">

        <div>

            <h1>
                Vehicle Management
            </h1>

            <p>
                Manage the DriveEase rental fleet.
            </p>

        </div>


        <a
            href="add-vehicle.php"
            class="btn btn-primary"
        >
            + Add Vehicle
        </a>

    </div>


    <!-- =================================================
         FILTER
    ================================================== -->

    <div class="filter-card">

        <form
            method="GET"
            class="filter-form"
        >


            <div class="form-group">

                <label>
                    Search
                </label>

                <input
                    type="text"
                    name="search"
                    placeholder="Search vehicle, plate, brand..."
                    value="<?= htmlspecialchars($search) ?>"
                >

            </div>


            <div class="form-group">

                <label>
                    Category
                </label>

                <select name="category_id">

                    <option value="">
                        All Categories
                    </option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?= (int) $category["category_id"] ?>"
                            <?= $categoryId == $category["category_id"] ? "selected" : "" ?>
                        >

                            <?= htmlspecialchars($category["category_name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="form-group">

                <label>
                    Status
                </label>

                <select name="status">

                    <option value="">
                        All Status
                    </option>

                    <?php foreach ($validStatuses as $item): ?>

                        <option
                            value="<?= htmlspecialchars($item) ?>"
                            <?= $status === $item ? "selected" : "" ?>
                        >

                            <?= htmlspecialchars($item) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Search
                </button>

            </div>


        </form>

    </div>


    <!-- =================================================
         VEHICLE TABLE
    ================================================== -->

    <div class="vehicle-card">


        <div class="vehicle-card-header">

            <h2>
                Vehicle Fleet
            </h2>

            <span class="result-count">

                <?= count($vehicles) ?>

                result<?= count($vehicles) === 1 ? "" : "s" ?>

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
                                Plate Number
                            </th>

                            <th>
                                Category
                            </th>

                            <th>
                                Transmission
                            </th>

                            <th>
                                Fuel
                            </th>

                            <th>
                                Rate / Day
                            </th>

                            <th>
                                Status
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


                                <!-- TRANSMISSION -->

                                <td>

                                    <?= htmlspecialchars($vehicle["transmission"]) ?>

                                </td>


                                <!-- FUEL -->

                                <td>

                                    <?= htmlspecialchars($vehicle["fuel_type"]) ?>

                                </td>


                                <!-- RATE -->

                                <td>

                                    <strong>

                                        ₱<?= number_format((float) $vehicle["daily_rate"], 2) ?>

                                    </strong>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <span
                                        class="status <?= getVehicleStatusClass(
                                          $vehicle["status"],
                                        ) ?>"
                                    >

                                        <?= htmlspecialchars($vehicle["status"]) ?>

                                    </span>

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
                    There are no vehicles matching your search.
                </p>

                <a
                    href="add-vehicle.php"
                    class="btn btn-primary"
                >
                    + Add Vehicle
                </a>

            </div>


        <?php endif; ?>


    </div>


</main>

