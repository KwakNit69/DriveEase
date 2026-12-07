/* Vehicle storefront shared by the customer and fleet workspaces. */

(() => {
  "use strict";

  const money = new Intl.NumberFormat("en-PH", {
    style: "currency",
    currency: "PHP",
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  });

  function element(tag, className, text) {
    const node = document.createElement(tag);

    node.className = className;

    if (text !== undefined) node.textContent = text;

    return node;
  }

  window.DriveEaseVehicleCatalog = {
    render(results, vehicles, role) {
      results.replaceChildren();

      if (!vehicles.length) {
        results.append(
          element("p", "catalog-empty", "No vehicles available right now. Check back soon."),
        );

        return;
      }

      const intro = element("div", "catalog-intro");

      intro.append(
        element("p", "catalog-kicker", "FIND YOUR NEXT DRIVE"),
        element("h3", "", "A car for every journey"),
        element(
          "p",
          "",
          "Explore the fleet and find the right fit for your plans. Prices shown are per day.",
        ),
      );

      if (role !== "customer") {
        const add = element("button", "vehicle-catalog-add", "Add vehicle");
        add.type = "button";
        add.addEventListener("click", () => window.DriveEaseVehicleDialogs?.openNew());
        intro.append(add);
      }

      const grid = element("div", "vehicle-catalog");

      for (const vehicle of vehicles) {
        const card = element("article", "vehicle-product");

        const media = element("div", "vehicle-product-media");

        const fallback = element("div", "vehicle-product-placeholder", "Photo coming soon");

        media.append(fallback);

        const safePath = (value) => {
          const raw = String(value || "")
            .replaceAll("\\", "/")
            .replace(/^\/?(?:DriveEase\/frontend\/)?/, "");

          return /^(?:uploads\/vehicles\/|assets\/uploads\/vehicles\/)[a-zA-Z0-9_.-]+$/.test(raw)
            ? "/DriveEase/frontend/" + raw
            : null;
        };

        const photos = (vehicle.photos || []).filter((p) => safePath(p.image_path));

        const cover = safePath(vehicle.image_path);

        if (cover && !photos.some((p) => safePath(p.image_path) === cover))
          photos.unshift({ image_path: vehicle.image_path, photo_view: "Other" });

        let image;

        const gallery = element("div", "vehicle-photo-tabs");
        gallery.setAttribute("role", "group");
        gallery.setAttribute("aria-label", vehicle.vehicle_name + " photo views");

        if (photos.length) {
          image = document.createElement("img");
          image.loading = "lazy";

          image.addEventListener("load", () => {
            fallback.hidden = true;
          });
          image.addEventListener("error", () => {
            image.hidden = true;
            fallback.hidden = false;
          });

          const choose = (p, button) => {
            image.hidden = false;
            image.alt =
              vehicle.vehicle_name + " — " + (p.photo_view === "Other" ? "Photo" : p.photo_view);
            image.src = safePath(p.image_path);
            for (const b of gallery.children) b.setAttribute("aria-pressed", String(b === button));
          };

          for (const p of photos) {
            const b = element("button", "", p.photo_view === "Other" ? "Photo" : p.photo_view);
            b.type = "button";
            b.setAttribute(
              "aria-label",
              "Show " +
                (p.photo_view === "Other" ? "vehicle" : p.photo_view.toLowerCase()) +
                " photo of " +
                vehicle.vehicle_name,
            );
            b.addEventListener("click", () => choose(p, b));
            gallery.append(b);
          }

          media.append(image);
          const initial = photos.findIndex((p) => safePath(p.image_path) === cover);
          const index = initial < 0 ? 0 : initial;
          choose(photos[index], gallery.children[index]);
        }

        const badge = element("span", "vehicle-product-status", vehicle.status || "Available");

        if (vehicle.status !== "Available") badge.classList.add("vehicle-product-status-muted");

        media.append(badge);

        const body = element("div", "vehicle-product-body");

        body.append(
          element(
            "p",
            "vehicle-product-brand",
            [vehicle.brand, vehicle.year].filter(Boolean).join(" · "),
          ),
          element("h3", "vehicle-product-name", vehicle.vehicle_name),
        );

        const specs = element("div", "vehicle-product-specs");

        for (const text of [
          vehicle.transmission,
          vehicle.seats ? vehicle.seats + " seats" : "",
          vehicle.fuel_type,
        ].filter(Boolean))
          specs.append(element("span", "", text));

        if (photos.length > 1) body.append(gallery);

        body.append(specs);

        const details = element("details", "vehicle-rental-info");

        details.append(element("summary", "", "Rental details"));

        details.append(
          element(
            "p",
            "",
            [vehicle.category_name, vehicle.brand, vehicle.model, vehicle.year]
              .filter(Boolean)
              .join(" · "),
          ),
        );

        if (vehicle.description) details.append(element("p", "", vehicle.description));

        details.append(
          element(
            "p",
            "",
            "An approved, valid driver’s license, signed rental agreement, counter payment, and vehicle inspection are required before release.",
          ),
        );

        details.append(
          element(
            "p",
            "",
            "Rates apply to each started 24-hour period. Check your pickup and return dates for booking availability.",
          ),
        );

        body.append(details);

        const bottom = element("div", "vehicle-product-bottom");

        const price = element("div", "vehicle-product-price");

        price.append(
          element("strong", "", money.format(Number(vehicle.daily_rate) || 0)),
          element("span", "", " / day"),
        );

        const button = element(
          "button",
          "vehicle-product-action",
          role === "customer" ? "Choose car →" : "Manage car →",
        );

        button.type = "button";

        button.setAttribute(
          "aria-label",
          (role === "customer" ? "Choose " : "Manage ") + vehicle.vehicle_name,
        );

        button.addEventListener("click", () => {
          const customer = role === "customer";

          const select = document.getElementById(customer ? "booking-vehicle" : "vehicle-edit");

          select.value = String(vehicle.vehicle_id);

          select.dispatchEvent(new Event("change", { bubbles: true }));

          if (customer) {
            window.DriveEaseBooking?.openDialog();
          } else {
            window.DriveEaseVehicleDialogs?.open(vehicle.vehicle_id);
          }
        });

        bottom.append(price, button);

        body.append(bottom);

        card.append(media, body);

        grid.append(card);
      }

      results.append(intro, grid);
    },
  };
})();
