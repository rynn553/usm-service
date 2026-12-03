// Shared service-form, active-request, payment-dialog, and navigation behavior.
// ===== assets/js/active-requests.js =====
(() => {
  function init(root) {
    if (!root) return;
    const checkboxes = [...root.querySelectorAll("[data-service-check]")];
    const hardwareId = root.dataset.hardwareId;
    const section = root.querySelector("[data-hardware-section]");
    const list = root.querySelector("[data-hardware-list]");
    const add = root.querySelector("[data-add-hardware]");
    const summary = root.querySelector("[data-service-summary]");
    const template = document.getElementById("hardware-row-template");
    let counter = 0;
    function update() {
      const checked = checkboxes.filter((x) => x.checked);
      section.hidden = !checked.some((x) => x.value === hardwareId);
      section
        .querySelectorAll("input,select,textarea,button")
        .forEach((x) => (x.disabled = section.hidden));
      summary.textContent = checked.length
        ? checked.map((x) => x.dataset.label).join(", ")
        : "Select service type";
      if (!section.hidden && !list.children.length) addRow();
    }
    function addRow(data = {}) {
      if (list.children.length >= 20) return;
      const node = template.content.firstElementChild.cloneNode(true);
      node.querySelectorAll("[data-field]").forEach((input) => {
        const key = input.dataset.field;
        input.name = `hardware[${counter}][${key}]`;
        input.value = data[key] ?? (key === "work_type" ? "replacement" : "");
      });
      counter++;
      const work = node.querySelector('[data-field="work_type"]');
      const old = node.querySelector("[data-old-fields]");
      const toggle = () => {
        old.hidden = work.value === "installation";
        old.querySelectorAll("input").forEach((x) => (x.disabled = old.hidden));
      };
      work.addEventListener("change", toggle);
      node
        .querySelector("[data-remove-hardware]")
        .addEventListener("click", () => {
          node.remove();
          if (!list.children.length && !section.hidden) addRow();
        });
      list.append(node);
      toggle();
      node
        .querySelectorAll("input,select,textarea")
        .forEach(
          (x) =>
            (x.disabled = section.hidden || (old.hidden && old.contains(x))),
        );
    }
    checkboxes.forEach((x) => x.addEventListener("change", update));
    add.addEventListener("click", () => addRow());
    root.multiSet = (ids, hardware) => {
      checkboxes.forEach(
        (x) => (x.checked = ids.map(String).includes(x.value)),
      );
      list.replaceChildren();
      counter = 0;
      update();
      if (!section.hidden) {
        list.replaceChildren();
        (hardware?.length ? hardware : [{}]).forEach(addRow);
      }
    };
    update();
  }
  document.querySelectorAll("[data-service-multi]").forEach(init);
})();

(() => {
  function update(form) {
    const owner = form.querySelector("[data-ownership]"),
      type = form.querySelector("[data-device-type]"),
      other = form.querySelector("[data-other-device]"),
      asset = form.querySelector("[data-asset-field]"),
      extra = form.querySelector("[data-accessory-other]"),
      box = form.querySelector("[data-other-accessory]");
    if (!owner) return;
    const isOther = type.value === "Other";
    other.hidden = !isOther;
    other.querySelector("input").required = isOther;
    asset.hidden = owner.value === "personal";
    asset.querySelector("input").disabled = owner.value === "personal";
    extra.hidden = !box.checked;
    extra.disabled = !box.checked;
  }
  function setup(form) {
    if (form.dataset.deviceReady) return;
    form.dataset.deviceReady = "1";
    form.addEventListener("change", () => update(form));
    update(form);
  }
  window.setDeviceForm = (form, data = {}) => {
    if (!form) return;
    setup(form);
    for (const [k, v] of Object.entries(data)) {
      if (k === "accessories") continue;
      const field = Array.from(form.elements).find((el) => el.name === k);
      if (field && typeof v === "string") field.value = v;
    }
    const acc = Array.isArray(data.accessories) ? data.accessories : [];
    form
      .querySelectorAll('input[name="accessories[]"]')
      .forEach((el) => (el.checked = acc.includes(el.value)));
    const known = ["Charger", "Mouse", "Laptop Bag", "Other"];
    const other = acc.find((v) => !known.includes(v));
    if (other) {
      form.querySelector("[data-other-accessory]").checked = true;
      form.querySelector("[data-accessory-other]").value =
        other === "Other" ? "" : other;
    }
    update(form);
  };
  document.addEventListener("DOMContentLoaded", () =>
    document.querySelectorAll("form").forEach((f) => {
      if (f.querySelector("[data-ownership]")) setup(f);
    }),
  );
})();
(() => {
  const dialog = document.getElementById("payment-dialog");
  const frame = document.getElementById("payment-frame");
  if (!dialog || !frame) return;

  let contentHeight = 720;
  const sizeFrame = () => {
    const maxHeight = Math.max(220, window.innerHeight - 150);
    const minHeight = Math.min(560, maxHeight);
    frame.style.height = Math.min(Math.max(minHeight, contentHeight), maxHeight) + "px";
  };

  document.querySelectorAll(".pay-trigger").forEach((trigger) =>
    trigger.addEventListener("click", () => {
      trigger.closest("details")?.removeAttribute("open");
      contentHeight = 720;
      frame.src = trigger.dataset.paymentUrl;
      dialog.showModal();
      sizeFrame();
    }),
  );
  dialog.querySelector("[data-close-payment]").addEventListener("click", () => dialog.close());
  dialog.addEventListener("click", (event) => {
    if (event.target === dialog) dialog.close();
  });
  window.addEventListener("resize", sizeFrame);
  window.addEventListener("message", (event) => {
    if (event.origin !== window.location.origin || event.source !== frame.contentWindow) return;
    if (event.data?.type === "payment-height" && Number.isFinite(event.data.height)) {
      contentHeight = Math.ceil(event.data.height);
      sizeFrame();
    }
  });
})();
(() => {
  const frame = document.getElementById("service-record-frame");
  const dialog = document.getElementById("new-service-record");
  const trigger = document.getElementById("new-record-trigger");
  if (!frame || !dialog || !trigger) return;

  let contentHeight = 720;
  const sizeFrame = () => {
    const maxHeight = Math.max(220, window.innerHeight - 150);
    const minHeight = Math.min(560, maxHeight);
    frame.style.height = Math.min(Math.max(minHeight, contentHeight), maxHeight) + "px";
  };

  trigger.addEventListener("click", () => {
    dialog.showModal();
    sizeFrame();
  });
  dialog.querySelector("[data-close-new-record]").addEventListener("click", () => dialog.close());
  dialog.addEventListener("click", (event) => {
    if (event.target === dialog) dialog.close();
  });
  window.addEventListener("resize", sizeFrame);

  window.addEventListener("message", (event) => {
    if (event.origin !== window.location.origin || event.source !== frame.contentWindow) return;
    if (event.data?.type === "service-record-cancel") {
      dialog.close();
      return;
    }
    if (event.data?.type !== "service-record-height" || !Number.isFinite(event.data.height)) return;
    contentHeight = Math.ceil(event.data.height);
    sizeFrame();
  });
})();
(() => {
  const records = JSON.parse(
    document.getElementById("active-records-json")?.textContent || "{}",
  );
  const detail = document.getElementById("details-dialog"),
    edit = document.getElementById("edit-dialog"),
    ready = document.getElementById("ready-dialog"),
    returned = document.getElementById("return-dialog"),
    deleted = document.getElementById("delete-dialog");
  if (!detail || !edit || !ready || !returned || !deleted) return;
  document
    .querySelectorAll(".dialog-close")
    .forEach((b) =>
      b.addEventListener("click", () => b.closest("dialog").close()),
    );
  document.querySelectorAll(".details-trigger").forEach((b) =>
    b.addEventListener("click", () => {
      const tpl = document.getElementById("active-data-" + b.dataset.id);
      if (!tpl) return;
      document
        .getElementById("details-body")
        .replaceChildren(tpl.content.cloneNode(true));
      detail.showModal();
    }),
  );
  document.querySelectorAll(".edit-trigger").forEach((b) =>
    b.addEventListener("click", () => {
      const r = records[b.dataset.id];
      if (!r) return;
      const set = (id, v) => (document.getElementById(id).value = v ?? "");
      set("edit-id", r.id);
      set("edit-name", r.requester_name);
      set("edit-department", r.department_id);
      set("edit-details", r.service_details);
      set("edit-cost", r.estimated_cost);
      set("edit-date", r.requested_date_input || "");
      set("edit-handler", r.handler_id);
      edit
        .querySelector("[data-service-multi]")
        .multiSet(r.service_type_ids, r.hardware);
      if (window.setDeviceForm)
        window.setDeviceForm(edit.querySelector("form"), r);
      edit.showModal();
    }),
  );
  document.querySelectorAll(".ready-trigger").forEach((b) =>
    b.addEventListener("click", () => {
      document.getElementById("ready-id").value = b.dataset.id;
      document.getElementById("ready-uid").textContent = b.dataset.uid;
      ready.showModal();
    }),
  );
  document.querySelectorAll(".return-trigger").forEach((b) =>
    b.addEventListener("click", () => {
      document.getElementById("return-id").value = b.dataset.id;
      document.getElementById("return-uid").textContent = b.dataset.uid;
      returned.showModal();
    }),
  );
  document.querySelectorAll(".delete-trigger").forEach((b) =>
    b.addEventListener("click", () => {
      document.getElementById("delete-id").value = b.dataset.id;
      document.getElementById("delete-uid").textContent = b.dataset.uid;
      deleted.showModal();
    }),
  );
  [detail, edit, ready, returned, deleted].forEach((d) =>
    d.addEventListener("click", (e) => {
      if (e.target === d) d.close();
    }),
  );
})();

// Keep the action menu above the table's scrolling/overflow container.
// The popup is temporarily moved to <body> while open, preserving its controls.
// Floating action menus: keep popover anchored to its own trigger even inside scrolling tables.
(() => {
  const menus = [...document.querySelectorAll(".active-action-menu")];
  if (!menus.length) return;
  const popups = new Map(
    menus.map((menu) => [menu, menu.querySelector(".active-action-popover")]),
  );
  let active = null;
  const gap = 7,
    edge = 10;
  function close(menu) {
    if (!menu) return;
    const popup = popups.get(menu);
    menu.open = false;
    if (popup && popup.parentElement !== menu) menu.appendChild(popup);
    if (popup) {
      popup.classList.remove("active-action-floating");
      popup.removeAttribute("style");
    }
    if (active === menu) active = null;
  }
  function place() {
    if (!active || !active.open) return;
    const popup = popups.get(active),
      trigger = active.querySelector("summary");
    if (!popup || !trigger) return;
    const r = trigger.getBoundingClientRect();
    const w = popup.offsetWidth,
      h = popup.offsetHeight;
    const upward =
      window.innerHeight - r.bottom < h + gap + edge && r.top > h + gap + edge;
    const top = upward ? r.top - h - gap : r.bottom + gap;
    popup.style.setProperty(
      "top",
      Math.max(edge, Math.min(top, window.innerHeight - h - edge)) + "px",
      "important",
    );
    popup.style.setProperty(
      "left",
      Math.max(edge, Math.min(r.right - w, window.innerWidth - w - edge)) +
        "px",
      "important",
    );
  }
  menus.forEach((menu) => {
    menu.addEventListener("toggle", () => {
      if (!menu.open) {
        if (active === menu) close(menu);
        return;
      }
      if (active && active !== menu) close(active);
      active = menu;
      const popup = popups.get(menu);
      if (!popup) return;
      popup.classList.add("active-action-floating");
      document.body.appendChild(popup);
      place();
    });
    const popup = popups.get(menu);
    popup
      ?.querySelectorAll("button,a")
      .forEach((control) =>
        control.addEventListener("click", () => close(menu)),
      );
  });
  document.addEventListener("pointerdown", (event) => {
    if (
      active &&
      !active.contains(event.target) &&
      !popups.get(active)?.contains(event.target)
    )
      close(active);
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") close(active);
  });
  window.addEventListener("resize", place);
  window.addEventListener("scroll", place, true);
})();


// ===== Shared sidebar controls =====
(() => {
  const toggle = document.querySelector(".menu-toggle");
  const menu = document.getElementById("sidebar-menu");
  if (!toggle || !menu) return;
  const mobile = window.matchMedia("(max-width: 800px)");
  const setMobileOpen = (open) => {
    menu.hidden = !open;
    toggle.setAttribute("aria-expanded", String(open));
    toggle.setAttribute("aria-label", open ? "Close navigation" : "Open navigation");
    toggle.title = open ? "Close navigation" : "Open navigation";
    toggle.classList.toggle("is-open", open);
  };
  const adapt = () => {
    if (mobile.matches) {
      toggle.hidden = false;
      setMobileOpen(false);
    } else {
      toggle.hidden = true;
      menu.hidden = false;
    }
  };
  toggle.addEventListener("click", () => setMobileOpen(menu.hidden));
  menu.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && mobile.matches) {
      setMobileOpen(false);
      toggle.focus();
    }
  });
  mobile.addEventListener("change", adapt);
  adapt();
})();


