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
    subscription = null,
    currentUser = null,
    staff = [],
    staffPayments = [];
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
  const unitLabel = (unit) => ({
    unit: "unit",
    piece: "pc",
    packet: "pkt",
    kg: "kg",
    g: "g",
    liter: "L",
    ml: "ml",
    box: "box",
    carton: "carton",
    dozen: "dozen",
    meter: "m",
  })[unit] || unit || "unit";
  async function bootstrap() {
    try {
      const [me, categories] = await Promise.all([
        api("me"),
        api("business-categories"),
      ]);
      currentUser = me;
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
      `₹499/month or ₹4,999/year after ${ends}. Payments are securely handled by Razorpay.`;
    const button = $("#stq-billing-button");
    const cycle = $("#stq-billing-cycle")?.value || "monthly";
    const price = $("#stq-billing-price");
    const period = $("#stq-billing-period");
    if (price && period) {
      price.textContent = cycle === "yearly" ? "₹4,999" : "₹499";
      period.textContent = cycle === "yearly" ? "per year" : "per month";
    }
    button.disabled = false;
    button.textContent = status === "trialing" && !subscription.intro_payment_paid
      ? "Pay ₹1 to activate intro"
      : subscription.gateway_configured
      ? status === "active"
        ? "Manage billing"
        : cycle === "yearly"
          ? "Choose ₹4,999 yearly"
          : "Choose ₹499 monthly"
      : "Razorpay setup pending";
  }
  async function openBilling() {
    if (!subscription) return;
    if (!subscription.gateway_configured) {
      message(
        "Stoqenta has one feature plan: ₹1 for the first 21 days, then ₹499/month or ₹4,999/year, with a 7-day payment notice period. Razorpay setup is pending.",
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
    const selectedOrganization = (currentUser?.organizations || []).find((item) => String(item.id) === String(org));
    if (selectedOrganization?.role_key === "owner") {
      try {
        staff = (await api(`organizations/${org}/members`)).items || [];
      } catch (_) { staff = []; }
    } else staff = [];
    try {
      const month = $("#stq-staff-payment-month")?.value || "";
      staffPayments = (await api(`organizations/${org}/staff-payments${month ? `?month=${encodeURIComponent(month)}` : ""}`)).items || [];
    } catch (_) { staffPayments = []; }
    render();
  }
  function render() {
    const byId = new Map(balances.map((b) => [String(b.product_id), b]));
    const customerSelect = $("#stq-udhari-customer");
    const selectedCustomer = customerSelect.value;
    customerSelect.innerHTML = '<option value="">New customer</option>' + customers.map((c) =>
      `<option value="${Number(c.id)}">${escapeHtml(c.name)}${c.phone ? " · " + escapeHtml(c.phone) : ""}</option>`
    ).join("");
    customerSelect.value = customers.some((c) => String(c.id) === selectedCustomer) ? selectedCustomer : "";
    customerSelect.dispatchEvent(new Event("change"));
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
          `<option value="${p.id}">${escapeHtml(p.name)} · ${escapeHtml(unitLabel(p.unit))}${p.sku ? " — " + escapeHtml(p.sku) : ""}</option>`,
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
          return `<tr><td>${escapeHtml(p.name)}</td><td>${escapeHtml(p.sku || "—")}</td><td>${escapeHtml(p.barcode || "Manual")}</td><td>${qty.toFixed(2)} ${escapeHtml(unitLabel(p.unit))}</td><td class="stq-status ${state[1]}">${state[0]}</td></tr>`;
        })
        .join("") ||
      '<tr><td colspan="5">No products yet. Add your first product above.</td></tr>';
    renderBusinessTools();
    renderStaff();
    renderStaffPayments();
    renderIntelligence(byId);
  }
  function renderStaff() {
    const card = $("#stq-staff-card"), body = $("#stq-staff-body"), org = $("#stq-organization").value;
    const selectedOrganization = (currentUser?.organizations || []).find((item) => String(item.id) === String(org));
    const owner = selectedOrganization?.role_key === "owner";
    card.hidden = !owner;
    if (!owner) return;
    body.innerHTML = staff.map((member) => `<tr><td>${escapeHtml(member.display_name)}</td><td>${escapeHtml(member.user_login)}</td><td>${escapeHtml(member.role_key)}</td><td>${escapeHtml(member.status)}</td></tr>`).join("") || '<tr><td colspan="4">No staff logins yet.</td></tr>';
  }
  function renderStaffPayments() {
    const select = $("#stq-staff-payment-staff"), label = $("#stq-staff-payment-staff-label"), body = $("#stq-staff-payments-body"), summary = $("#stq-staff-payment-summary"), org = $("#stq-organization").value;
    const selectedOrganization = (currentUser?.organizations || []).find((item) => String(item.id) === String(org));
    const owner = selectedOrganization?.role_key === "owner";
    const people = owner ? staff.filter((member) => member.status === "active") : [{ user_id: currentUser.id, display_name: "My login", user_login: "" }];
    select.innerHTML = people.map((member) => `<option value="${Number(member.user_id)}">${escapeHtml(member.display_name)}${member.user_login ? ` · ${escapeHtml(member.user_login)}` : ""}</option>`).join("");
    label.hidden = !owner;
    const totals = new Map();
    staffPayments.forEach((payment) => totals.set(payment.staff_name || "Staff", (totals.get(payment.staff_name || "Staff") || 0) + Number(payment.amount || 0)));
    summary.innerHTML = [...totals.entries()].map(([name, amount]) => `<span><strong>₹${Number(amount).toFixed(2)}</strong>${escapeHtml(name)} this period</span>`).join("") || '<span><strong>₹0</strong>No staff payments recorded</span>';
    body.innerHTML = staffPayments.map((payment) => `<tr><td>${escapeHtml(payment.payment_date)}</td><td>${escapeHtml(payment.staff_name)}</td><td>${escapeHtml(payment.payment_type)}</td><td>₹${Number(payment.amount || 0).toFixed(2)}</td><td>${escapeHtml(payment.recorded_by_name || payment.staff_name)}</td></tr>`).join("") || '<tr><td colspan="5">No staff payments recorded yet.</td></tr>';
  }
  function renderBusinessTools() {
    $("#stq-purchase-supplier").innerHTML =
      '<option value="">No supplier selected</option>' +
      suppliers.map((s) => `<option value="${s.id}">${escapeHtml(s.name)}${s.phone ? " · " + escapeHtml(s.phone) : ""}</option>`).join("");
    const rows = [
      ...udhari.slice(0, 8).map((e) => ({
        type: e.entry_type === "payment" ? "Udhari payment" : "Udhari credit",
        person: e.customer_name || "Customer",
        amount: `${e.entry_type === "payment" ? "−" : "+"}₹${Number(e.amount || 0).toFixed(2)}`,
        status: `${e.customer_balance == null ? "Balance unavailable" : `Balance ₹${Number(e.customer_balance).toFixed(2)}`}${e.created_by_name ? ` · By ${e.created_by_name}` : ""}`,
        entryId: e.id,
      })),
      ...purchases.slice(0, 8).map((p) => ({
        type: "Supplier purchase",
        person: p.supplier_name || "Supplier",
        amount: `₹${Number(p.amount || 0).toFixed(2)}`,
        status: `${p.status} · due ₹${Math.max(0, Number(p.amount || 0) - Number(p.paid_amount || 0)).toFixed(2)}${p.created_by_name ? ` · By ${p.created_by_name}` : ""}`,
      })),
    ];
    $("#stq-business-ledger").innerHTML = rows
      .map((r) => `<tr><td>${escapeHtml(r.type)}</td><td>${escapeHtml(r.person)}</td><td>${escapeHtml(r.amount)}</td><td>${escapeHtml(r.status)}${r.entryId ? ` <button type="button" class="stq-button stq-secondary" data-whatsapp-entry="${Number(r.entryId)}">WhatsApp draft</button>` : ""}</td></tr>`)
      .join("") || '<tr><td colspan="4">No udhari or supplier purchases yet.</td></tr>';
    $("#stq-sync-status").textContent = navigator.onLine ? "● Synced" : "● Offline — changes wait";
  }
  function openUdhariDraft(entry) {
    const raw = String(entry.customer_phone || "").trim(), digits = raw.replace(/\D/g, "");
    const phone = digits.length === 10 ? `91${digits}` : digits;
    if (!/^\d{11,15}$/.test(phone) || (!raw.startsWith("+") && digits.length !== 10 && !(digits.length === 12 && digits.startsWith("91")))) { message("Add a valid customer WhatsApp number including country code.", true); return; }
    if (entry.customer_balance == null || !Number.isFinite(Number(entry.customer_balance))) { message("Balance unavailable. Refresh after updating the server.", true); return; }
    const balance = Number(entry.customer_balance);
    if (balance <= 0) { message("This customer has no outstanding balance in this store.", true); return; }
    const store = $("#stq-store").selectedOptions[0]?.textContent || "our store";
    const text = `Hello ${entry.customer_name || "Customer"}, your outstanding balance at ${store} is ₹${balance.toFixed(2)}. Please contact the store for details. Thank you.`;
    window.open(`https://wa.me/${phone}?text=${encodeURIComponent(text)}`, "_blank", "noopener,noreferrer");
  }
  $("#stq-business-ledger").addEventListener("click", (event) => {
    const button = event.target.closest("[data-whatsapp-entry]");
    if (!button) return;
    const entry = udhari.find((e) => String(e.id) === button.dataset.whatsappEntry);
    if (entry) openUdhariDraft(entry);
  });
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
      lastHardwareBarcode = "";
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
  // A manual selection or change of movement starts a new scan batch.
  $("#stq-movement-product").addEventListener("change", () => { lastHardwareBarcode = ""; });
  $("#stq-movement-type").addEventListener("change", () => { lastHardwareBarcode = ""; });
  $("#stq-store").addEventListener("change", () => { lastHardwareBarcode = ""; });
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
      if (!Number.isFinite(data.quantity) || data.quantity <= 0)
        throw new Error("Enter a quantity greater than zero. Decimal values like 0.5 kg are allowed.");
      const productBalance = balances.find((item) => Number(item.product_id) === data.product_id);
      const available = Number(productBalance?.quantity || 0);
      if (data.movement_type === "stock_out" && data.quantity > available) {
        const shortage = data.quantity - Math.max(available, 0);
        const product = products.find((item) => Number(item.id) === data.product_id);
        const ok = window.confirm(`Only ${available} ${unitLabel(product?.unit)} are in stock. This stock-out needs ${data.quantity}, so ${shortage} ${unitLabel(product?.unit)} will be recorded as a shortage.\n\nContinue and save this owner-visible shortage record?`);
        if (!ok) return;
        data.allow_shortage = true;
      }
      await api(
        `organizations/${$("#stq-organization").value}/stock-movements`,
        {
          method: "POST",
          headers: { "Idempotency-Key": crypto.randomUUID() },
          body: JSON.stringify(data),
        },
      );
      // Never carry a previous batch into the next saved movement.
      lastHardwareBarcode = "";
      message("Stock movement recorded.");
      await refresh();
    } catch (err) {
      message(err.message, true);
    } finally {
      button.disabled = false;
    }
  });
  $("#stq-udhari-customer").addEventListener("change", (e) => {
    const form = $("#stq-udhari-form");
    form.elements.customer_name.required = !e.target.value;
    form.elements.customer_name.disabled = !!e.target.value;
    form.elements.customer_phone.disabled = !!e.target.value;
  });
  $("#stq-udhari-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      if (data.entry_type === "payment" && !data.customer_id) {
        throw new Error("Select an existing customer to record a payment.");
      }
      data.store_id = Number($("#stq-store").value);
      data.amount = Number(data.amount);
      if (data.entry_type === "credit" && !data.customer_id && !String(data.customer_phone || "").trim()) throw new Error("Ask for the customer's WhatsApp number before saving Udhari.");
      const created = await api(`organizations/${$("#stq-organization").value}/udhari`, { method: "POST", body: JSON.stringify(data) });
      e.target.reset();
      $("#stq-udhari-customer").dispatchEvent(new Event("change"));
      await refresh();
      if (created.entry_type === "credit" && created.customer_phone) {
        message("Udhari saved. Opening a WhatsApp reminder—review it and tap Send yourself.");
        openUdhariDraft(created);
      } else message("Udhari entry saved.");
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
  $("#stq-staff-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.username = String(data.username || "").trim().replace(/\s+/g, "");
      data.username = data.username.toLowerCase();
      await api(`organizations/${$("#stq-organization").value}/members`, { method: "POST", body: JSON.stringify({ ...data, default_store_id: Number($("#stq-store").value) }) });
      e.target.reset();
      message("Staff login created. Give the user their own User ID and password privately.");
      await refresh();
    } catch (err) { message(err.message, true); } finally { button.disabled = false; }
  });
  $("#stq-staff-payment-form").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.submitter;
    button.disabled = true;
    try {
      const data = formObject(e.target);
      data.staff_user_id = Number(data.staff_user_id || 0);
      data.amount = Number(data.amount);
      if (!Number.isFinite(data.amount) || data.amount <= 0) throw new Error("Enter an amount greater than zero.");
      if (!data.payment_date) delete data.payment_date;
      data.store_id = Number($("#stq-store").value);
      await api(`organizations/${$("#stq-organization").value}/staff-payments`, { method: "POST", body: JSON.stringify(data) });
      e.target.reset();
      message("Staff payment saved with today’s date when no date is selected.");
      await refresh();
    } catch (err) { message(err.message, true); } finally { button.disabled = false; }
  });
  $("#stq-staff-payment-month").addEventListener("change", () => refresh());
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
    window.StoqentaLanguage?.apply(e.target.value);
    message(e.target.value === "en" ? "Language changed." : "Language changed. More screens will follow your selected language.");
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
