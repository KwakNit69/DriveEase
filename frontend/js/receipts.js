(() => {
  "use strict";
  window.DriveEaseReceipts = {
    async open(paymentId) {
      let dialog = document.getElementById("receipt-dialog");
      if (!dialog) {
        dialog = document.createElement("dialog");
        dialog.id = "receipt-dialog";
        dialog.className = "receipt-dialog";
        document.body.append(dialog);
      }
      dialog.replaceChildren();
      const header = document.createElement("div");
      header.className = "receipt-actions";
      const close = document.createElement("button");
      close.type = "button";
      close.textContent = "Close";
      close.onclick = () => dialog.close();
      header.append(close);
      dialog.append(header);
      const content = document.createElement("div");
      content.className = "receipt-paper";
      content.textContent = "Loading receipt…";
      dialog.append(content);
      dialog.showModal();
      try {
        const response = await window.DriveEaseHttp.fetch(
          "/DriveEase/backend/api/receipt.php?payment_id=" + encodeURIComponent(paymentId),
          { credentials: "same-origin", cache: "no-store" },
        );
        const data = await response.json();
        if (!response.ok) throw Error(data.message);
        content.replaceChildren();
        const title = document.createElement("h2");
        title.textContent = data.company;
        content.append(title);
        const subtitle = document.createElement("p");
        subtitle.textContent = "Counter payment receipt";
        content.append(subtitle);
        const p = data.payment;
        for (const [label, value] of [
          ["Reference", p.reference_no],
          ["Date", p.payment_date],
          ["Reservation", "#" + p.reservation_id],
          ["Customer", p.customer_name],
          ["Vehicle", p.vehicle_name + " · " + p.plate_number],
          ["Method", p.payment_method],
          [
            "Received",
            new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" }).format(p.amount),
          ],
        ]) {
          const row = document.createElement("p");
          const key = document.createElement("strong");
          key.textContent = label + ": ";
          row.append(key, document.createTextNode(value || "—"));
          content.append(row);
        }
        const notice = document.createElement("small");
        notice.textContent = data.notice;
        content.append(notice);
        const print = document.createElement("button");
        print.type = "button";
        print.textContent = "Print receipt";
        print.onclick = () => window.print();
        header.prepend(print);
      } catch (e) {
        content.textContent = e.message;
      }
    },
  };
})();
