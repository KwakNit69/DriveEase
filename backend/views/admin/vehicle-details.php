<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $created
 * @var mixed $galleryImage
 * @var mixed $image
 * @var mixed $images
 * @var mixed $mainImage
 * @var mixed $statusClass
 * @var mixed $updated
 * @var mixed $vehicle
 * @var mixed $vehicleId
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
                Vehicle Details
            </h1>

            <p>
                View complete vehicle information.
            </p>

        </div>


        <div class="header-actions">


            <a
                href="vehicles.php"
                class="btn btn-secondary"
            >
                ← Back
            </a>


            <a
                href="edit-vehicle.php?id=<?= (int) $vehicleId ?>"
                class="btn btn-primary"
            >
                Edit Vehicle
            </a>


        </div>


    </div>


    <!-- =================================================
         SUCCESS MESSAGE
    ================================================== -->

    <?php if ($created): ?>

        <div class="alert alert-success">

            Vehicle was successfully added to the fleet.

        </div>

    <?php endif; ?>


    <?php if ($updated): ?>

        <div class="alert alert-success">

            Vehicle information was successfully updated.

        </div>

    <?php endif; ?>


    <!-- =================================================
         VEHICLE HERO
    ================================================== -->

    <div class="vehicle-card">


        <div class="vehicle-hero">


            <!-- =============================================
                 MAIN IMAGE
            ============================================== -->

            <div class="hero-image">


                <?php $mainImage = vehicleImageUrl($vehicle["image_path"]); ?>


                <?php if ($mainImage !== ""): ?>


                    <img
                        src="<?= htmlspecialchars($mainImage) ?>"
                        alt="<?= htmlspecialchars($vehicle["vehicle_name"]) ?>"
                        onerror="showMainImageError(this)"
                    >


                    <div
                        class="image-error"
                        style="display:none;"
                    >

                        <div class="image-error-icon">
                            <span class="de-icon de-icon-car" aria-hidden="true"></span>
                        </div>

                        <div>
                            Vehicle image could not be loaded.
                        </div>

                    </div>


                <?php else: ?>


                    <div class="no-main-image">

                        <div class="no-main-image-icon">
                            <span class="de-icon de-icon-car" aria-hidden="true"></span>
                        </div>

                        <div>
                            No vehicle image available.
                        </div>

                    </div>


                <?php endif; ?>


            </div>


            <!-- =============================================
                 VEHICLE INFORMATION
            ============================================== -->

            <div class="hero-info">


                <?php if (!empty($vehicle["category_name"])): ?>


                    <div class="vehicle-category">

                        <?= htmlspecialchars($vehicle["category_name"]) ?>

                    </div>


                <?php endif; ?>


                <h2>

                    <?= htmlspecialchars($vehicle["vehicle_name"]) ?>

                </h2>


                <div class="plate-number">

                    Plate Number:

                    <strong>

                        <?= htmlspecialchars($vehicle["plate_number"]) ?>

                    </strong>

                </div>


                <span
                    class="status <?= htmlspecialchars($statusClass) ?>"
                >

                    <?= htmlspecialchars($vehicle["status"]) ?>

                </span>


                <div class="rate">


                    <div class="rate-label">

                        Daily Rental Rate

                    </div>


                    <div class="rate-value">

                        ₱<?= number_format((float) $vehicle["daily_rate"], 2) ?>


                        <span>
                            / day
                        </span>


                    </div>


                </div>


                <a
                    href="edit-vehicle.php?id=<?= (int) $vehicleId ?>"
                    class="btn btn-primary"
                >
                    Edit Vehicle
                </a>


            </div>


        </div>


    </div>


    <!-- =================================================
         VEHICLE SPECIFICATIONS
    ================================================== -->

    <div class="info-card">


        <h3>
            Vehicle Specifications
        </h3>


        <div class="info-grid">


            <!-- VEHICLE ID -->

            <div class="info-item">

                <div class="info-label">
                    Vehicle ID
                </div>

                <div class="info-value">

                    #<?= (int) $vehicle["vehicle_id"] ?>

                </div>

            </div>


            <!-- CATEGORY -->

            <div class="info-item">

                <div class="info-label">
                    Category
                </div>

                <div class="info-value">

                    <?= htmlspecialchars($vehicle["category_name"] ?? "Uncategorized") ?>

                </div>

            </div>


            <!-- BRAND -->

            <div class="info-item">

                <div class="info-label">
                    Brand
                </div>

                <div class="info-value">

                    <?= !empty($vehicle["brand"])
                      ? htmlspecialchars($vehicle["brand"])
                      : "Not specified" ?>

                </div>

            </div>


            <!-- MODEL -->

            <div class="info-item">

                <div class="info-label">
                    Model
                </div>

                <div class="info-value">

                    <?= !empty($vehicle["model"])
                      ? htmlspecialchars($vehicle["model"])
                      : "Not specified" ?>

                </div>

            </div>


            <!-- YEAR -->

            <div class="info-item">

                <div class="info-label">
                    Year
                </div>

                <div class="info-value">

                    <?= !empty($vehicle["year"])
                      ? htmlspecialchars($vehicle["year"])
                      : "Not specified" ?>

                </div>

            </div>


            <!-- TRANSMISSION -->

            <div class="info-item">

                <div class="info-label">
                    Transmission
                </div>

                <div class="info-value">

                    <?= htmlspecialchars($vehicle["transmission"]) ?>

                </div>

            </div>


            <!-- FUEL -->

            <div class="info-item">

                <div class="info-label">
                    Fuel Type
                </div>

                <div class="info-value">

                    <?= htmlspecialchars($vehicle["fuel_type"]) ?>

                </div>

            </div>


            <!-- SEATS -->

            <div class="info-item">

                <div class="info-label">
                    Seats
                </div>

                <div class="info-value">

                    <?= !empty($vehicle["seats"]) ? (int) $vehicle["seats"] : "Not specified" ?>

                </div>

            </div>


            <!-- DAILY RATE -->

            <div class="info-item">

                <div class="info-label">
                    Daily Rate
                </div>

                <div class="info-value">

                    ₱<?= number_format((float) $vehicle["daily_rate"], 2) ?>

                </div>

            </div>


            <!-- STATUS -->

            <div class="info-item">

                <div class="info-label">
                    Current Status
                </div>

                <div class="info-value">

                    <?= htmlspecialchars($vehicle["status"]) ?>

                </div>

            </div>


            <!-- PLATE NUMBER -->

            <div class="info-item">

                <div class="info-label">
                    Plate Number
                </div>

                <div class="info-value">

                    <?= htmlspecialchars($vehicle["plate_number"]) ?>

                </div>

            </div>


        </div>


    </div>


    <!-- =================================================
         DESCRIPTION
    ================================================== -->

    <div class="info-card">


        <h3>
            Vehicle Description
        </h3>


        <?php if (!empty($vehicle["description"])): ?>


            <div class="description">

                <?= htmlspecialchars($vehicle["description"]) ?>

            </div>


        <?php else: ?>


            <div class="description">

                No description has been added for this vehicle.

            </div>


        <?php endif; ?>


    </div>


    <!-- =================================================
         IMAGE GALLERY
    ================================================== -->

    <div class="info-card">


        <h3>
            Vehicle Images
        </h3>


        <?php if (!empty($images)): ?>


            <div class="gallery">


                <?php foreach ($images as $image): ?>


                    <?php $galleryImage = vehicleImageUrl($image["image_path"]); ?>


                    <?php if ($galleryImage !== ""): ?>


                        <div class="gallery-item">


                            <img
                                src="<?= htmlspecialchars($galleryImage) ?>"
                                alt="Vehicle Image"
                                onclick="openImage(this.src)"
                                onerror="showGalleryImageError(this)"
                            >


                            <?php if ((int) $image["is_primary"] === 1): ?>


                                <div class="primary-badge">

                                    PRIMARY

                                </div>


                            <?php endif; ?>


                        </div>


                    <?php endif; ?>


                <?php endforeach; ?>


            </div>


            <?php if (empty($images)): ?>


                <div class="no-gallery">

                    No vehicle images available.

                </div>


            <?php endif; ?>


        <?php else: ?>


            <div class="no-gallery">

                No vehicle images available.

            </div>


        <?php endif; ?>


    </div>


    <!-- =================================================
         RECORD INFORMATION
    ================================================== -->

    <div class="info-card">


        <h3>
            Record Information
        </h3>


        <div class="record-grid">


            <!-- CREATED -->

            <div class="info-item">

                <div class="info-label">
                    Created At
                </div>

                <div class="info-value">

                    <?php if (!empty($vehicle["created_at"])) {
                      echo date("F d, Y h:i A", strtotime($vehicle["created_at"]));
                    } else {
                      echo "Not available";
                    } ?>

                </div>

            </div>


            <!-- UPDATED -->

            <div class="info-item">

                <div class="info-label">
                    Last Updated
                </div>

                <div class="info-value">

                    <?php if (!empty($vehicle["updated_at"])) {
                      echo date("F d, Y h:i A", strtotime($vehicle["updated_at"]));
                    } else {
                      echo "Not available";
                    } ?>

                </div>

            </div>


        </div>


    </div>


</main>

<script>

/*
|--------------------------------------------------------------------------
| MAIN IMAGE ERROR
|--------------------------------------------------------------------------
*/

function showMainImageError(image)
{
    image.style.display = "none";

    const errorBox =
        image.nextElementSibling;

    if (errorBox) {

        errorBox.style.display = "flex";

    }
}


/*
|--------------------------------------------------------------------------
| GALLERY IMAGE ERROR
|--------------------------------------------------------------------------
*/

function showGalleryImageError(image)
{
    const galleryItem =
        image.closest(".gallery-item");

    if (galleryItem) {

        galleryItem.innerHTML = `
            <div
                style="
                    width:100%;
                    height:100%;
                    min-height:150px;
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    flex-direction:column;
                    color:#9ca3af;
                    background:#f3f4f6;
                    text-align:center;
                    font-size:12px;
                    padding:15px;
                "
            >
                <div
                    style="
                        font-size:30px;
                        margin-bottom:8px;
                    "
                >
                    <span class="de-icon de-icon-car" aria-hidden="true"></span>
                </div>

                Image unavailable
            </div>
        `;

    }
}


/*
|--------------------------------------------------------------------------
| IMAGE LIGHTBOX
|--------------------------------------------------------------------------
*/

function openImage(src)
{
    const overlay =
        document.createElement("div");


    overlay.style.position =
        "fixed";

    overlay.style.top =
        "0";

    overlay.style.left =
        "0";

    overlay.style.width =
        "100%";

    overlay.style.height =
        "100%";

    overlay.style.background =
        "rgba(0, 0, 0, 0.90)";

    overlay.style.display =
        "flex";

    overlay.style.alignItems =
        "center";

    overlay.style.justifyContent =
        "center";

    overlay.style.zIndex =
        "9999";

    overlay.style.cursor =
        "pointer";

    overlay.style.padding =
        "30px";


    const image =
        document.createElement("img");


    image.src = src;


    image.style.maxWidth =
        "95%";

    image.style.maxHeight =
        "90%";

    image.style.objectFit =
        "contain";

    image.style.borderRadius =
        "10px";

    image.style.boxShadow =
        "0 10px 40px rgba(0,0,0,0.4)";


    overlay.appendChild(image);


    document.body.appendChild(
        overlay
    );


    overlay.addEventListener(
        "click",
        function()
        {
            overlay.remove();
        }
    );
}


/*
|--------------------------------------------------------------------------
| ESC KEY CLOSES LIGHTBOX
|--------------------------------------------------------------------------
*/

document.addEventListener(
    "keydown",
    function(event)
    {

        if (event.key === "Escape")
        {

            const overlay =
                document.querySelector(
                    'body > div[style*="9999"]'
                );

            if (overlay) {

                overlay.remove();

            }

        }

    }
);

</script>

