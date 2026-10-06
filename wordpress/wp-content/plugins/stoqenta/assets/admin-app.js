(() => {
  "use strict";
  const cfg = window.stoqentaLocal;
  const $ = (s) => document.querySelector(s);
  let products = [],
    balances = [],
    movements = [],
    customers = [],
    suppliers = [],
    udhari = [],
    purchases = [],
    subscription = null;
  const api = async (path, options = {}) => {
    const response = await fetch(cfg.apiBase + path, {
      ...options,
      headers: {
        "Content-Type": "application/json",
        "X-WP-Nonce": cfg.nonce,
        ...(options.headers || {}),
      },
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || "Request failed");
    return data;
  };
  const message = (text, error = false) => {
    const el = $("#stq-message");
    el.textContent = text;
    el.classList.toggle("error", error);
    el.hidden = false;
    setTimeout(() => (el.hidden = true), 5000);
  };
  const formObject = (form) => Object.fromEntries(new FormData(form).entries());
  async function bootstrap() {
    try {
      const [me, categories] = await Promise.all([
        api("me"),
        api("business-categories"),
      ]);
      $("#stq-category").innerHTML = categories.items
        .map((c) => `<option value="${c.id}">${escapeHtml(c.name)}</option>`)
        .join("");
      if (!me.organizations.length) {
        $("#stq-setup").hidden = false;
        return;
      }
      $("#stq-organization").innerHTML = me.organizations
        .map((o) => `<option value="${o.id}">${escapeHtml(o.name)}</option>`)
        .join("");
      await loadStores();
    } catch (e) {
      message(e.message, true);
    }
  }
  async function loadStores() {
    const org = $("#stq-organization").value;
    const [data, billing] = await Promise.all([
      api(`organizations/${org}/stores`),
      api(`organizations/${org}/subscription`),
    ]);
    subscription = billing;
    if (!data.items.length) {
      $("#stq-workspace").hidden = true;
      $("#stq-store-setup").hidden = false;
      return;
    }
    $("#stq-store-setup").hidden = true;
    $("#stq-workspace").hidden = false;
    $("#stq-store").innerHTML = data.items
      .map((s) => `<option value="${s.id}">${escapeHtml(s.name)}</option>`)
      .join("");
    renderBilling();
    await refresh();
    maybeStartTour();
  }
  function renderBilling() {
    if (!subscription) return;
    const status = subscription.status,
      ends = new Date(subscription.trial_ends_at).toLocaleDateString("en-IN", {
        day: "numeric",
        month: "short",
        year: "numeric",
      }),
      labels = {
        active: ["SUBSCRIPTION ACTIVE", "Your plan renews automatically"],
        grace_period: [
          "PAYMENT NOTICE",
          `${subscription.grace_days_remaining} days to complete payment`,
        ],
        payment_required: ["PAYMENT REQUIRED", "Inventory updates are paused"],
        trialing: [
          "₹1 / 21-DAY INTRO",
          `${subscription.trial_days_remaining} intro day(s) remaining`,
        ],
      },
      label = labels[status] || labels.trialing;
    $("#stq-billing-kicker").textContent = label[0];
    $("#stq-billing-title").textContent = label[1];
    $("#stq-billing-copy").textContent =
      subscription.notice ||
      `₹299/month or ₹2,988/year after ${ends}. Payments are securely handled by Razorpay.`;
    const button = $("#stq-billing-button");
    const cycle = $("#stq-billing-cycle")?.value || "monthly";
    const price = $("#stq-billing-price");
    const period = $("#stq-billing-period");
    if (price && period) {
      price.textContent = cycle === "yearly" ? "₹2,988" : "₹299";
      period.textContent = cycle === "yearly" ? "per year" : "per month";
    }
    button.disabled = false;
    button.textContent = status === "trialing"
      ? subscription.intro_payment_paid
        ? `₹1 paid · regular plan due after ${ends}`
        : "Pay ₹1 to activate intro"
      : subscription.gateway_configured
      ? status === "active"
        ? "Manage billing"
        : "Pay securely"
      : "Razorpay setup pending";
  }
  async function openBilling() {
    if (!subscription) return;
    if (!subscription.gateway_configured) {
      message(
        "Stoqenta has one feature plan: ₹1 for the first 21 days, then ₹299/month or ₹2,988/year, with a 7-day payment notice period. Razorpay setup is pending.",
      );
      return;
    }
    const button = $("#stq-billing-button");
    button.disabled = true;
    try {
      const checkout = await api(
        `organizations/${$("#stq-organization").value}/subscription/checkout`,
        {
          method: "POST",
          body: JSON.stringify({
            billing_cycle: $("#stq-billing-cycle")?.value || "monthly",
          }),
        },
      );
      if (!checkout.checkout_url)
        throw new Error("Checkout link is not available.");
      window.open(checkout.checkout_url, "_blank", "noopener");
    } catch (error) {
      message(error.message, true);
    } finally {
      button.disabled = false;
    }
  }
  async function refresh() {
    const org = $("#stq-organization").value,
      store = $("#stq-store").value;
    if (!org || !store) return;
    const [p, b, m, c, s, u, pur] = await Promise.all([
      api(`organizations/${org}/products?per_page=100`),
      api(`organizations/${org}/inventory?store_id=${store}`),
      api(
        `organizations/${org}/stock-movements?store_id=${store}&per_page=100`,
      ),
      api(`organizations/${org}/customers`),
      api(`organizations/${org}/suppliers`),
      api(`organizations/${org}/udhari?store_id=${store}`),
      api(`organizations/${org}/purchases?store_id=${store}`),
    ]);
    products = p.items;
    balances = b.items;
    movements = m.items;
    customers = c.items;
    suppliers = s.items;
    udhari = u.items;
    purchases = pur.items;
    render();
  }
  function render() {
    const byId = new Map(balances.map((b) => [String(b.product_id), b]));
    $("#stq-product-count").textContent = products.length;
    $("#stq-unit-count").textContent = balances
      .reduce((n, b) => n + Number(b.quantity), 0)
      .toFixed(2);
    $("#stq-low-count").textContent = products.filter(
      (p) =>
        Number((byId.get(String(p.id)) || {}).quantity || 0) <=
        Number(p.minimum_stock || 0),
    ).length;
    $("#stq-movement-product").innerHTML = products
      .map(
        (p) =>
          `<option value="${p.id}">${escapeHtml(p.name)}${p.sku ? " — " + escapeHtml(p.sku) : ""}</option>`,
      )
      .join("");
    $("#stq-inventory-body").innerHTML =
      products
        .map((p) => {
          const qty = Number((byId.get(String(p.id)) || {}).quantity || 0),
            min = Number(p.minimum_stock || 0),
            state =
              qty < 0
                ? [`Mismatch: ${Math.abs(qty)} unit(s) not entered`, "out"]
                : qty === 0
                  ? ["Out of stock", "out"]
                : qty <= min
                  ? ["Low stock", "low"]
                  : ["Good stock", "good"];
          return `<tr><td>${escapeHtml(p.name)}</td><td>${escapeHtml(p.sku || "—")}</td><td>${escapeHtml(p.barcode || "—")}</td><td>${qty.toFixed(2)}</td><td class="stq-status ${state[1]}">${state[0]}</td></tr>`;
        })
        .join("") ||
      '<tr><td colspan="5">No products yet. Add your first product above.</td></tr>';
    renderBusinessTools();
    renderIntelligence(byId);
  }
  function renderBusinessTools() {
    $("#stq-purchase-supplier").innerHTML =
      '<option value="">No supplier selected</option>' +
      suppliers.map((s) => `<option value="${s.id}">${escapeHtml(s.name)}${s.phone ? " · " + escapeHtml(s.phone) : ""}</option>`).join("");
    const outstanding = new Map();
    udhari.forEach((e) => {
      const key = String(e.customer_id), amount = Number(e.amount || 0);
      outstanding.set(key, (outstanding.get(key) || 0) + (e.entry_type === "payment" ? -amount : amount));
    });
    const rows = [
      ...udhari.slice(0, 8).map((e) => ({
        type: e.entry_type === "payment" ? "Udhari payment" : "Udhari credit",
        person: e.customer_name || "Customer",
        amount: `${e.entry_type === "payment" ? "−" : "+"}₹${Number(e.amount || 0).toFixed(2)}`,
        status: `Balance ₹${Number(outstanding.get(String(e.customer_id)) || 0).toFixed(2)}`,
      })),
      ...purchases.slice(0, 8).map((p) => ({
        type: "Supplier purchase",
        person: p.supplier_name || "Supplier",
        amount: `₹${Number(p.amount || 0).toFixed(2)}`,
        status: `${p.status} · due ₹${Math.max(0, Number(p.amount || 0) - Number(p.paid_amount || 0)).toFixed(2)}`,
      })),
    ];
    $("#stq-business-ledger").innerHTML = rows
      .map((r) => `<tr><td>${escapeHtml(r.type)}</td><td>${escapeHtml(r.person)}</td><td>${escapeHtml(r.amount)}</td><td>${escapeHtml(r.status)}</td></tr>`)
      .join("") || '<tr><td colspan="4">No udhari or supplier purchases yet.</td></tr>';
    $("#stq-sync-status").textContent = navigator.onLine ? "● Synced" : "● Offline — changes wait";
  }
  function renderIntelligence(byId) {
    const sold = new Map();
    movements.forEach((m) => {
      const delta = Number(m.quantity_delta);
      if (delta < 0)
        sold.set(
          String(m.product_id),
          (sold.get(String(m.product_id)) || 0) + Math.abs(delta),
        );
    });
    const ranked = products
        .map((p) => ({
          product: p,
          stock: Number((byId.get(String(p.id)) || {}).quantity || 0),
          sold: sold.get(String(p.id)) || 0,
        }))
        .sort((a, b) => b.sold - a.sold),
      active = ranked.filter((x) => x.sold > 0),
      best = active[0],
      average = active.length
        ? active.reduce((n, x) => n + x.sold, 0) / active.length
        : 0,
      notices = [];
    ranked.forEach((x, index) => {
      const min = Number(x.product.minimum_stock || 0);
      if (x.stock < 0)
        notices.push({
          level: "urgent",
          title: `Check the opening stock for ${x.product.name}`,
          copy: `${Math.abs(x.stock)} more unit(s) were sold than recorded. The sale was saved; add the missed stock or perform a physical count to reconcile it.`,
        });
      else if (x.stock === 0)
        notices.push({
          level: "urgent",
          title: `Restock ${x.product.name} now`,
          copy: `Out of stock after ${x.sold} units sold or removed.`,
        });
      else if (x.stock <= Math.max(min, x.sold * 0.35))
        notices.push({
          level: "warning",
          title: `${x.product.name} is running low`,
          copy: `${x.stock} remaining. Recent Stock Out is ${x.sold}; consider replenishing soon.`,
        });
      else if (index === 0 && x.sold > 0)
        notices.push({
          level: "good",
          title: `${x.product.name} is your best seller`,
          copy: `${x.sold} units sold or removed in the current activity window.`,
        });
      else if (x.sold >= average && x.sold > 0)
        notices.push({
          level: "info",
          title: `${x.product.name} is an average mover`,
          copy: `${x.sold} units moved out, close to the store average of ${average.toFixed(1)}.`,
        });
    });
    $("#stq-ai-summary").innerHTML =
      `<span><strong>${best ? escapeHtml(best.product.name) : "Waiting for sales"}</strong>Best seller</span><span><strong>${ranked.filter((x) => x.stock <= Number(x.product.minimum_stock || 0)).length}</strong>Need attention</span><span><strong>${active.length}</strong>Products selling</span>`;
    $("#stq-ai-notices").innerHTML =
      notices
        .slice(0, 6)
        .map(
          (n) =>
            `<article class="stq-ai-notice ${n.level}"><span>${n.level === "urgent" ? "!" : n.level === "good" ? "★" : "↗"}</span><div><strong>${escapeHtml(n.title)}</strong><p>${escapeHtml(n.copy)}</p></div></article>`,
        )
        .join("") ||
      '<p class="stq-ai-empty">Record Stock Out transactions to unlock selling insights.</p>';
    sendInventoryNotice(notices);
  }
  function sendInventoryNotice(notices) {
    if (
      !notices.length ||
      !("Notification" in window) ||
      Notification.permission !== "granted"
    )
      return;
    const urgent = notices.find(
      (n) => n.level === "urgent" || n.level === "warning",
    );
    if (!urgent) return;
    const key = `stoqenta_notice_${new Date().toISOString().slice(0, 10)}_${urgent.title}`;
    if (localStorage.getItem(key)) return;
    new Notification("Stoqenta inventory notice", {
      body: `${urgent.title}. ${urgent.copy}`,
    });
    localStorage.setItem(key, "1");
  }
  const escapeHtml = (v) =>
    String(v).replace(
      /[&<>'"]/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          "'": "&#39;",
          '"': "&quot;",
        })[c],
    );
  let lastHardwareBarcode = "";
  const hardwareInput = $("#stq-hardware-scan"),
    hardwareStatus = $("#stq-hardware-status");
  function scannerBeep() {
    try {
      const AudioContext = window.AudioContext || window.webkitAudioContext,
        context = new AudioContext(),
        oscillator = context.createOscillator(),
        gain = context.createGain();
      oscillator.frequency.value = 1180;
      gain.gain.setValueAtTime(0.12, context.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, context.currentTime + 0.09);
      oscillator.connect(gain);
      gain.connect(context.destination);
      oscillator.start();
      oscillator.stop(context.currentTime + 0.09);
      oscillator.onended = () => context.close();
    } catch (_) {}
  }
  function acceptHardwareBarcode(rawBarcode) {
    const barcode = String(rawBarcode || "").replace(/[\r\n\t]/g, "").trim().slice(0, 190);
    hardwareInput.value = "";
    if (barcode.length < 3) {
      hardwareStatus.textContent = "Scan was too short. Please try again.";
      hardwareStatus.classList.add("error");
      return;
    }
    const product = products.find((item) => String(item.barcode || "") === barcode);
    if (!product) {
      const barcodeField = document.querySelector('#stq-product-form [name="barcode"]'),
        nameField = document.querySelector('#stq-product-form [name="name"]');
      barcodeField.value = barcode;
      hardwareStatus.textContent = `New barcode ${barcode}. Add the product name once.`;
      hardwareStatus.classList.add("error");
      message(`New barcode ${barcode}. Enter the product name and save it once.`);
      nameField.focus();
      return;
    }
    const productSelect = $("#stq-movement-product"),
      quantity = document.querySelector('#stq-movement-form [name="quantity"]'),
      repeated = lastHardwareBarcode === barcode;
    productSelect.value = String(product.id);
    quantity.value = String(repeated ? Math.max(1, Number(quantity.value) || 1) + 1 : 1);
    lastHardwareBarcode = barcode;
    hardwareStatus.classList.remove("error");
    hardwareStatus.textContent = `${product.name} detected${repeated ? ` again · quantity ${quantity.value}` : " · ready to confirm"}.`;
    scannerBeep();
    message(`${product.name} scanned successfully.`);
    setTimeout(() => hardwareInput.focus(), 80);
  }
  hardwareInput.addEventListener("keydown", (event) => {
    if (event.key !== "Enter" && event.key !== "Tab") return;
    event.preventDefault();
    acceptHardwareBarcode(hardwareInput.value);
  });
  hardwareInput.addEventListener("input", () => {
    if (/[\r\n\t]/.test(hardwareInput.value)) acceptHardwareBarcode(hardwareInput.value);
  });
  $("#stq-organization-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.business_category_id = Number(data.business_category_id);
      await api("organizations", {
        method: "POST",
        body: JSON.stringify(data),
      });
      location.reload();
    } catch (err) {
      message(err.message, true);
    } finally {
      button.disabled = false;
    }
  });
  $("#stq-store-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.code = String(data.code || "MAIN")
        .toUpperCase()
        .replace(/[^A-Z0-9_-]/g, "");
      await api(`organizations/${$("#stq-organization").value}/stores`, {
        method: "POST",
        body: JSON.stringify(data),
      });
      message("Store created. Opening your inventory workspace…");
      await loadStores();
    } catch (err) {
      message(err.message, true);
    } finally {
      button.disabled = false;
    }
  });
  $("#stq-product-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.minimum_stock = Number(data.minimum_stock);
      if (data.purchase_price === "") delete data.purchase_price;
      else data.purchase_price = Number(data.purchase_price);
      if (data.selling_price === "") delete data.selling_price;
      else data.selling_price = Number(data.selling_price);
      await api(`organizations/${$("#stq-organization").value}/products`, {
        method: "POST",
        body: JSON.stringify(data),
      });
      e.target.reset();
      message("Product added.");
      await refresh();
    } catch (err) {
      message(err.message, true);
    } finally {
      button.disabled = false;
    }
  });
  $("#stq-movement-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.product_id = Number(data.product_id);
      data.store_id = Number($("#stq-store").value);
      data.quantity = Number(data.quantity);
      await api(
        `organizations/${$("#stq-organization").value}/stock-movements`,
        {
          method: "POST",
          headers: { "Idempotency-Key": crypto.randomUUID() },
          body: JSON.stringify(data),
        },
      );
      message("Stock movement recorded.");
      await refresh();
    } catch (err) {
      message(err.message, true);
    } finally {
      button.disabled = false;
    }
  });
  $("#stq-udhari-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.store_id = Number($("#stq-store").value);
      data.amount = Number(data.amount);
      await api(`organizations/${$("#stq-organization").value}/udhari`, { method: "POST", body: JSON.stringify(data) });
      e.target.reset();
      message("Udhari entry saved.");
      await refresh();
    } catch (err) { message(err.message, true); } finally { button.disabled = false; }
  });
  $("#stq-supplier-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      await api(`organizations/${$("#stq-organization").value}/suppliers`, { method: "POST", body: JSON.stringify(formObject(e.target)) });
      e.target.reset();
      message("Supplier saved.");
      await refresh();
    } catch (err) { message(err.message, true); } finally { button.disabled = false; }
  });
  $("#stq-purchase-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.store_id = Number($("#stq-store").value);
      data.supplier_id = Number(data.supplier_id || 0);
      data.amount = Number(data.amount);
      data.paid_amount = Number(data.paid_amount || 0);
      await api(`organizations/${$("#stq-organization").value}/purchases`, { method: "POST", body: JSON.stringify(data) });
      e.target.reset();
      message("Purchase saved.");
      await refresh();
    } catch (err) { message(err.message, true); } finally { button.disabled = false; }
  });
  document.querySelectorAll("[data-export]").forEach((button) => button.addEventListener("click", async () => {
    try {
      const kind = button.dataset.export, data = await api(`organizations/${$("#stq-organization").value}/exports/${kind}?store_id=${$("#stq-store").value}`),
        blob = new Blob([data.content], { type: "text/csv;charset=utf-8" }),
        url = URL.createObjectURL(blob), a = document.createElement("a");
      a.href = url; a.download = data.filename; a.click(); URL.revokeObjectURL(url);
    } catch (err) { message(err.message, true); }
  }));
  $("#stq-language").addEventListener("change", (e) => {
    localStorage.setItem("stoqenta_language", e.target.value);
    message("Language preference saved. Full translations will use this setting.");
  });
  $("#stq-billing-button").addEventListener("click", openBilling);
  $("#stq-billing-cycle")?.addEventListener("change", renderBilling);
  const tourSteps = [
    {
      target: "overview",
      title: "Welcome to your workspace",
      copy: "This overview keeps the most important store actions one click away.",
    },
    {
      target: "store",
      title: "Choose the correct store",
      copy: "Always confirm the business and store before recording inventory.",
    },
    {
      target: "metrics",
      title: "See stock health instantly",
      copy: "Products, total units, and low-stock risk update whenever a movement is confirmed.",
    },
    {
      target: "product",
      title: "Add your catalogue",
      copy: "Create each product with its SKU, barcode, unit, and minimum stock level.",
    },
    {
      target: "movement",
      title: "Record Stock In or Stock Out",
      copy: "Select a product and movement. Inventory changes only when you press Confirm movement.",
    },
    {
      target: "inventory",
      title: "Review live balances",
      copy: "Use the inventory list to spot low and out-of-stock products before ordering.",
    },
  ];
  let tourIndex = 0;
  function showTourStep() {
    document
      .querySelectorAll(".stq-tour-focus")
      .forEach((el) => el.classList.remove("stq-tour-focus"));
    const step = tourSteps[tourIndex],
      target = document.querySelector(`[data-tour="${step.target}"]`),
      tour = $("#stq-tour"),
      popover = tour.querySelector(".stq-tour-popover");
    if (!target) return finishTour();
    target.classList.add("stq-tour-focus");
    target.scrollIntoView({ behavior: "smooth", block: "center" });
    tour.hidden = false;
    $("#stq-tour-count").textContent =
      `STEP ${tourIndex + 1} OF ${tourSteps.length}`;
    $("#stq-tour-title").textContent = step.title;
    $("#stq-tour-copy").textContent = step.copy;
    $("#stq-tour-next").textContent =
      tourIndex === tourSteps.length - 1 ? "Finish" : "Next";
    requestAnimationFrame(() => {
      const rect = target.getBoundingClientRect(),
        mobile = innerWidth <= 900;
      if (!mobile) {
        popover.style.top = `${Math.min(innerHeight - popover.offsetHeight - 20, Math.max(20, rect.bottom + 14))}px`;
        popover.style.left = `${Math.min(innerWidth - popover.offsetWidth - 20, Math.max(20, rect.left))}px`;
      }
    });
  }
  function startTour() {
    tourIndex = 0;
    showTourStep();
  }
  function finishTour() {
    document
      .querySelectorAll(".stq-tour-focus")
      .forEach((el) => el.classList.remove("stq-tour-focus"));
    $("#stq-tour").hidden = true;
    localStorage.setItem("stoqenta_tour_complete", "1");
  }
  function maybeStartTour() {
    if (localStorage.getItem("stoqenta_tour_complete") !== "1")
      setTimeout(startTour, 500);
  }
  $("#stq-tour-next").addEventListener("click", () => {
    if (++tourIndex >= tourSteps.length) finishTour();
    else showTourStep();
  });
  $("#stq-tour-skip").addEventListener("click", finishTour);
  $("#stq-tour-start").addEventListener("click", startTour);
  document.querySelectorAll("[data-movement]").forEach((button) =>
    button.addEventListener("click", () => {
      const type = $("#stq-movement-type");
      type.value = button.dataset.movement;
      document
        .querySelector('[data-tour="movement"]')
        .scrollIntoView({ behavior: "smooth", block: "center" });
      setTimeout(() => hardwareInput.focus(), 350);
    }),
  );
  document
    .querySelectorAll("[data-scroll]")
    .forEach((button) =>
      button.addEventListener("click", () =>
        document
          .querySelector(`[data-tour="${button.dataset.scroll}"]`)
          ?.scrollIntoView({ behavior: "smooth", block: "start" }),
      ),
    );
  $("#stq-enable-notices").addEventListener("click", async () => {
    if (!("Notification" in window))
      return message("Desktop notices are not supported on this device.", true);
    const permission = await Notification.requestPermission();
    message(
      permission === "granted"
        ? "Desktop inventory notices enabled."
        : "Notification permission was not granted.",
      permission !== "granted",
    );
  });
  $("#stq-organization").addEventListener("change", loadStores);
  $("#stq-store").addEventListener("change", refresh);
  $("#stq-refresh").addEventListener("click", refresh);
  bootstrap();
})();
