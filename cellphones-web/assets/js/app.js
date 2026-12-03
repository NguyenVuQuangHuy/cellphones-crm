"use strict";

const shop = window.CPS_STORE;
const signedIn = Number(shop?.user || 0) > 0;
const state = { products: [], category: "Tất cả", cart: signedIn ? [] : loadCart() };
let serverCart, cartBusy = signedIn, loadingCatalog = false;
let catalogSnapshot;
const portal = document.querySelector(".cps-portal");
const $ = (s, root = portal) => root.querySelector(s);
const $$ = (s, root = portal) => [...root.querySelectorAll(s)];
const money = (n) => new Intl.NumberFormat("vi-VN", { style: "currency", currency: "VND", maximumFractionDigits: 0 }).format(Number(n) || 0);
const escapeHtml = (value) => String(value ?? "").replace(/[&<>'"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "'": "&#39;", '"': "&quot;" }[c]));

function loadCart() {
  try {
    const data = JSON.parse(localStorage.getItem("cellphones-cart") || "[]");
    if (!Array.isArray(data)) return [];
    return data.filter(item => item && Number.isSafeInteger(Number(item.product_id)) && Number(item.product_id) > 0
        && Number.isInteger(Number(item.qty)) && Number(item.qty) > 0 && Number.isFinite(Number(item.price)))
      .map(item => ({...item, product_id: Number(item.product_id), qty: Math.min(99, Number(item.qty))}));
  }
  catch { return []; }
}
async function shopRequest(op, data = {}) {
  const body = new URLSearchParams({action:"cps_store", nonce:shop.nonce, data:JSON.stringify({...data, op})});
  const response = await fetch(shop.ajax, {method:"POST", body, credentials:"same-origin"});
  const packet = await response.json();
  if (!packet?.success) throw new Error(packet?.data?.message || "Phiên đã hết hạn. Vui lòng tải lại trang.");
  return packet.data;
}
function useServerCart(cart) {
  serverCart = cart;
  const last = $("[data-last-receipt]");
  const receipt = cart.receipt;
  last.hidden = !receipt;
  last.textContent = receipt ? `Báo giá gần nhất: ${receipt.reference} · ${money(receipt.total)} · ${receipt.payment === "test" ? "Thanh toán thử" : "COD"}` : "";
  state.cart = cart.items.map(item => ({...item}));
  updateCartCount();
  if ($("#view-cart").classList.contains("active")) renderCart();
}
async function saveCart() {
  if (signedIn) {
    cartBusy = true;
    $("#cart-sync").textContent = "Đang lưu giỏ hàng…";
    try {
      const result = await shopRequest("cart", {token:serverCart.token, revision:serverCart.revision, items:state.cart});
      useServerCart(result.cart);
      $("#cart-sync").textContent = result.cart.order_id ? "Đã đồng bộ giỏ hàng với Odoo." : "Đã lưu giỏ hàng.";
    } catch (error) {
      useServerCart(serverCart);
      $("#cart-sync").textContent = error.message;
      toast(error.message);
      return false;
    } finally { cartBusy = false; }
    return true;
  }
  try { localStorage.setItem("cellphones-cart", JSON.stringify(state.cart)); } catch { /* The cart stays available on this page. */ }
  updateCartCount();
  return true;
}
function updateCartCount() { $("#cart-count").textContent = state.cart.reduce((sum, item) => sum + item.qty, 0); }
function toast(text) { const el = $("#toast"); el.textContent = text; el.classList.add("show"); clearTimeout(toast.timer); toast.timer = setTimeout(() => el.classList.remove("show"), 2600); }

function showView(name, moveFocus = true) {
  $$(".view").forEach(v => v.classList.toggle("active", v.id === `view-${name}`));
  $$(".nav-link").forEach(button => {
    const active = button.dataset.view === name;
    button.classList.toggle("active", active);
    if (active) button.setAttribute("aria-current", "page");
    else button.removeAttribute("aria-current");
  });
  $("#main-nav").classList.remove("open"); $(".menu-toggle").setAttribute("aria-expanded", "false");
  if (name === "cart") renderCart();
  if (moveFocus) {
    const heading = $(`#view-${name} h1`);
    heading.tabIndex = -1;
    heading.focus({ preventScroll: true });
    window.scrollTo({ top: 0, behavior: "instant" });
  }
}

function showPanel(id) {
  $$(".subtab").forEach(button => {
    const active = button.dataset.panel === id;
    button.classList.toggle("active", active);
    button.setAttribute("aria-selected", String(active));
    button.tabIndex = active ? 0 : -1;
  });
  $$(".subpanel").forEach(panel => {
    panel.classList.toggle("active", panel.id === id);
    panel.setAttribute("role", "tabpanel");
    panel.setAttribute("aria-labelledby", `tab-${panel.id}`);
  });
}

async function api(action, data = {}) {
  const response = await fetch(window.CELLPHONES_API_URL || "api.php", { method: "POST", headers: { "Content-Type": "application/json; charset=utf-8" }, body: JSON.stringify({ action, data }) });
  let result; try { result = await response.json(); } catch { throw new Error("Máy chủ trả dữ liệu không hợp lệ."); }
  if (!response.ok || !result.ok) throw new Error(result.message || "Không thể hoàn tất yêu cầu.");
  return result;
}

async function loadProducts() {
  if (loadingCatalog) return;
  loadingCatalog = true;
  try {
    const result = await api("get_products");
    const items = result.data.items || [];
    const snapshot = JSON.stringify(items);
    const changed = snapshot !== catalogSnapshot;
    catalogSnapshot = snapshot;
    if (changed) state.products = items;
    const source = { mock_fallback: `Dữ liệu mô phỏng · ${state.products.length} sản phẩm`, cache: "Danh mục từ Odoo", odoo_live: "Đồng bộ trực tiếp từ Odoo", fallback_on_error: "Odoo tạm gián đoạn · đang dùng dữ liệu dự phòng" }[result.data.source] || `${state.products.length} sản phẩm`;
    $("#source-label").textContent = source;
    if (changed || $("#product-grid [data-reload]")) {
      state.products.sort((a, b) => Number(b.qty_available > 0) - Number(a.qty_available > 0));
      fillProductSelects(); renderFilters(); renderProducts();
      const detail = $("#product-detail");
      if (detail.open) {
        const id = $("[data-detail-add]", detail).dataset.add;
        if (state.products.some(p => String(p.id) === id)) openProduct(id);
        else { detail.close(); toast("Sản phẩm này đã được gỡ khỏi danh mục."); }
      }
    }
  } catch (error) { $("#product-grid").innerHTML = `<div class="empty">${escapeHtml(error.message)} <button type="button" data-reload>Tải lại danh mục</button></div>`; $("#source-label").textContent = "Chưa tải được dữ liệu"; }
  finally { loadingCatalog = false; }
}

function fillProductSelects() {
  const options = state.products.map(p => `<option value="${p.id}">${escapeHtml(p.default_code)} · ${escapeHtml(p.name)}</option>`).join("");
  for (const select of [$("#consult-product"),$("#ticket-product")]) {
    const selected = select.value;
    select.replaceChildren(select.options[0]);
    select.insertAdjacentHTML("beforeend", options);
    select.value = [...select.options].some(option => option.value === selected) ? selected : "";
  }
}
function renderFilters() {
  const order = ["Tất cả", "Điện thoại", "Laptop", "Tablet", "Đồng hồ thông minh", "Âm thanh", "Phụ kiện"];
  if (state.products.some(p => p.category === "Khác")) order.push("Khác");
  $("#category-filters").innerHTML = order.map(name => {
    const count = name === "Tất cả" ? state.products.length : state.products.filter(p => p.category === name).length;
    const active = name === state.category;
    return `<button class="filter-btn ${active ? "active" : ""}" aria-pressed="${active}" data-category="${escapeHtml(name)}">${escapeHtml(name)} <span class="filter-count">(${count})</span></button>`;
  }).join("");
}
function searchText(value) {
  return value.trim().toLocaleLowerCase("vi").normalize("NFD").replace(/\p{M}/gu, "").replace(/đ/g, "d");
}
function stockLabel(product) {
  const quantity = Number(product.qty_available);
  return quantity > 0 ? `Còn hàng · ${quantity} sản phẩm` : "Liên hệ để kiểm tra hàng";
}
function productPhoto(p) {
  if (p.image) return p.image;
  if (p.model_photo) return (shop?.assets || "assets/") + "products/" + encodeURIComponent(p.model_photo);
  const families = {"Điện thoại":"phone",Laptop:"laptop",Tablet:"tablet","Đồng hồ thông minh":"watch","Âm thanh":"audio","Phụ kiện":"accessories"};
  const family = families[p.category];
  return (shop?.assets || "assets/") + (family ? `category-${family}.webp` : "tech-hero.webp");
}
function openProduct(id) {
  const product = state.products.find(p => Number(p.id) === Number(id));
  if (!product) return;
  const dialog = $("#product-detail");
  $("#product-detail-title").textContent = product.name;
  $("[data-detail-photo]").src = productPhoto(product);
  $("[data-detail-caption]").textContent = product.image || product.model_photo ? "" : "Ảnh minh họa nhóm sản phẩm";
  const source = $("[data-photo-source]", dialog);
  source.hidden = !product.photo_source;
  if (product.photo_source) source.href = product.photo_source;
  else source.removeAttribute("href");
  const specs = $("[data-detail-specs]", dialog);
  specs.replaceChildren();
  for (const spec of product.specs || []) {
    const label = document.createElement("dt"), value = document.createElement("dd");
    label.textContent = spec.label; value.textContent = spec.value;
    specs.append(label,value);
  }
  $("[data-detail-code]", dialog).textContent = [product.category, product.default_code].filter(Boolean).join(" · ");
  $("[data-detail-price]", dialog).textContent = money(product.list_price);
  const stock = $("[data-detail-stock]", dialog);
  stock.textContent = stockLabel(product);
  stock.classList.toggle("available", Number(product.qty_available) > 0);
  $("[data-detail-desc]", dialog).textContent = product.description_sale || "Liên hệ tư vấn để biết thêm thông tin về sản phẩm.";
  $("[data-detail-add]", dialog).dataset.add = product.id;
  $("[data-detail-consult]", dialog).dataset.consult = product.id;
  if (!dialog.open) dialog.showModal();
}
function renderProducts() {
  if (!$("#category-filters").childElementCount) return;
  const term = searchText($("#product-search").value);
  const stockOnly = $("#stock-only").checked;
  const list = state.products.filter(p => (state.category === "Tất cả" || p.category === state.category)
    && (!stockOnly || Number(p.qty_available) > 0) && searchText(`${p.name} ${p.default_code} ${p.category}`).includes(term));
  const sort = $("#product-sort").value;
  if (sort !== "stock") list.sort((a, b) => (sort === "asc" ? 1 : -1) * (a.list_price - b.list_price));
  $("#filter-summary").textContent = `${list.length} sản phẩm phù hợp.`;
  $("#product-grid").innerHTML = list.length ? list.map(p => {
    const quantity = Number(p.qty_available);
    return `<article class="product-card">
      <figure class="product-photo"><img loading="lazy" decoding="async" src="${escapeHtml(productPhoto(p))}" alt="">${p.image || p.model_photo ? "" : "<figcaption>Ảnh minh họa</figcaption>"}</figure>
      <h3><button class="product-name" type="button" data-product="${Number(p.id)}" aria-haspopup="dialog">${escapeHtml(p.name)}</button></h3>
      <div class="meta"><span>${escapeHtml(p.category)}</span><span>${escapeHtml(p.default_code)}</span></div>
      <p class="desc">${escapeHtml(p.description_sale || "Thông tin bảo hành đang cập nhật.")}</p>
      <div class="price">${money(p.list_price)}</div>
      <div class="stock ${quantity > 0 ? "available" : ""}">${stockLabel(p)}</div>
      <div class="card-actions"><button data-consult="${Number(p.id)}">Tư vấn</button><button class="add" data-add="${Number(p.id)}">Thêm vào giỏ</button></div>
    </article>`;
  }).join("") : '<div class="empty">Chưa có sản phẩm phù hợp. <button type="button" data-reset-filters>Xóa bộ lọc</button></div>';
}
async function addToCart(id) {
  const product = state.products.find(p => Number(p.id) === Number(id)); if (!product) return;
  const found = state.cart.find(i => i.product_id === Number(id));
  if (found && found.qty >= 99) { toast("Mỗi sản phẩm được đặt tối đa 99 chiếc."); return; }
  if (found) found.qty += 1; else state.cart.push({ product_id: Number(id), qty: 1, name: product.name, code: product.default_code, price: Number(product.list_price) });
  if (await saveCart()) toast(`Đã thêm ${product.name} vào giỏ`);
}
function renderCart() {
  const box = $("#cart-items");
  box.innerHTML = state.cart.length ? state.cart.map(item => {
    const id = escapeHtml(item.product_id);
    const name = escapeHtml(item.name);
    return `<div class="cart-row">
      <div>
        <h3>${name}</h3>
        <p>${escapeHtml(item.code)}</p>
        <button class="remove" data-remove="${id}" aria-label="Xóa ${name} khỏi giỏ">Xóa</button>
      </div>
      <div class="qty" role="group" aria-label="Số lượng ${name}">
        <button data-qty="${id}" data-delta="-1" ${item.qty <= 1 ? "disabled" : ""} aria-label="Giảm số lượng ${name}">−</button>
        <span>${escapeHtml(item.qty)}</span>
        <button data-qty="${id}" data-delta="1" ${item.qty >= 99 ? "disabled" : ""} aria-label="Tăng số lượng ${name}">+</button>
      </div>
      <strong>${money(item.price * item.qty)}</strong>
    </div>`;
  }).join("") : '<div class="empty">Giỏ hàng đang trống. <button type="button" data-view="products" data-catalog>Chọn sản phẩm</button></div>';
  const subtotal = state.cart.reduce((sum, i) => sum + i.price * i.qty, 0); $("#subtotal").textContent = money(subtotal); $("#vat").textContent = money(subtotal * .1); $("#estimate").textContent = money(subtotal * 1.1);
}

function normalizePhone(value) { let digits = String(value).replace(/\D/g, ""); if (digits.startsWith("84") && digits.length === 11) digits = `0${digits.slice(2)}`; return digits; }
function validateForm(form) {
  $$(".field-error", form).forEach(error => error.remove());
  $$(".invalid", form).forEach(field => {
    field.classList.remove("invalid");
    field.removeAttribute("aria-invalid");
    field.removeAttribute("aria-describedby");
  });
  const fields = $$("input, select, textarea", form);
  for (const field of fields) {
    const value = field.value.trim();
    let hint = "";
    if (field.required && !value) hint = "Vui lòng điền trường này.";
    else if (["phone", "partner_phone"].includes(field.name)) {
      const phone = normalizePhone(value);
      if (!/^0[35789][0-9]{8}$/.test(phone)) hint = "Nhập số di động Việt Nam hợp lệ.";
      else field.value = phone;
    } else if (field.type === "email" && !field.checkValidity()) {
      hint = "Nhập địa chỉ email hợp lệ.";
    }
    if (hint) {
      const error = document.createElement("span");
      error.className = "field-error";
      error.id = `${form.id}-${field.name}-error`;
      error.textContent = hint;
      field.after(error);
      field.classList.add("invalid");
      field.setAttribute("aria-invalid", "true");
      field.setAttribute("aria-describedby", error.id);
    }
  }
  const firstInvalid = $(".invalid", form);
  if (!firstInvalid) return true;
  message(form, "Vui lòng kiểm tra các trường được đánh dấu.", "error");
  firstInvalid.focus();
  return false;
}
function message(form, text, type = "success", copy = "") {
  const box = $(".form-message", form); box.className = `form-message show ${type}`; box.innerHTML = `${escapeHtml(text)}${copy ? ` <button type="button" class="copy-code" data-copy="${escapeHtml(copy)}">Sao chép mã</button>` : ""}`;
}
function formData(form) { return Object.fromEntries(new FormData(form).entries()); }
async function submit(form, action, transform, success) {
  const button = $(".submit-btn", form);
  if (button.disabled || !validateForm(form)) return;
  const label = button.textContent;
  button.disabled = true;
  button.setAttribute("aria-busy", "true");
  button.textContent = action === "check_ticket" ? "Đang tra cứu…" : "Đang gửi yêu cầu…";
  try { const result = await api(action, transform(formData(form))); success(result); }
  catch (error) { message(form, error.message, "error"); }
  finally {
    button.disabled = false;
    button.removeAttribute("aria-busy");
    button.textContent = label;
  }
}

function renderTicket(data) {
  const order = [1, 2, 11, 12, 13, 6], currentIndex = order.indexOf(Number(data.stage_id));
  const labels = { 1: "Mới tiếp nhận", 2: "Đang xác minh", 11: "Chờ khách / linh kiện", 12: "Đang xử lý", 13: "Đã giải quyết", 6: "Đóng" };
  const steps = order.map((id, index) => {
    const status = index === currentIndex ? "current" : index < currentIndex ? "done" : "";
    return `<li class="step ${status}" ${status === "current" ? 'aria-current="step"' : ""}>${labels[id]}</li>`;
  }).join("");
  const repairs = (data.repairs || []).map(repair => `<div class="repair">
    <strong>${escapeHtml(repair.name)}</strong>
    <span>${escapeHtml(repair.state_label)} · ${repair.under_warranty ? "Trong bảo hành" : "Ngoài bảo hành"}</span>
  </div>`).join("");
  const updated = data.updated_at ? ` · Cập nhật ${escapeHtml(data.updated_at)}` : "";
  return `<article class="ticket-card">
    <div class="ticket-top">
      <div>
        ${data.ticket_ref ? `<p class="ticket-ref">Phiếu #${escapeHtml(data.ticket_ref)}</p>` : ""}
        <h2>${escapeHtml(data.subject || data.device_name || "Thiết bị bảo hành")}</h2>
        <p>${escapeHtml(data.branch_label)}${updated}</p>
      </div>
      <span class="status-chip${data.sla_paused ? " paused" : ""}">${data.sla_paused ? "SLA đang tạm dừng" : escapeHtml(data.stage_name)}</span>
    </div>
    <ol class="stepper" aria-label="Tiến độ bảo hành">${steps}</ol>
    ${repairs ? `<div class="repairs"><h3>Lệnh sửa chữa kỹ thuật</h3>${repairs}</div>` : ""}
  </article>`;
}

portal.addEventListener("click", async (event) => {
  if (signedIn && (cartBusy || !serverCart) && event.target.closest("[data-add],[data-qty],[data-remove]")) {
    toast(serverCart ? "Đang lưu giỏ hàng, vui lòng đợi." : "Đang tải tài khoản. Nếu chưa kết nối được, hãy tải lại trang.");
    return;
  }
  const productButton = event.target.closest("[data-product]");
  if (productButton) { openProduct(productButton.dataset.product); return; }
  if (event.target.closest("[data-detail-add], [data-detail-consult]")) $("#product-detail").close();
  const retry = event.target.closest("[data-reload]");
  if (retry) {
    retry.disabled = true;
    $("#source-label").textContent = "Đang tải danh mục…";
    await loadProducts();
    return;
  }
  if (event.target.closest("[data-reset-filters]")) {
    $("#product-search").value = "";
    $("#stock-only").checked = false;
    state.category = "Tất cả";
    renderFilters();
    renderProducts();
    $("#product-search").focus();
    return;
  }
  const nav = event.target.closest("[data-view]");
  if (nav) {
    if (nav.dataset.openPanel) showPanel(nav.dataset.openPanel);
    showView(nav.dataset.view);
    if (nav.hasAttribute("data-catalog")) {
      $("#products-catalog-title").focus();
      $("#catalog").scrollIntoView({block: "start"});
    }
  }
  const filter = event.target.closest("[data-category]");
  if (filter) {
    state.category = filter.dataset.category;
    $$(".filter-btn").forEach(button => {
      button.classList.toggle("active", button === filter);
      button.setAttribute("aria-pressed", String(button === filter));
    });
    renderProducts();
  }
  const add = event.target.closest("[data-add]"); if (add) addToCart(add.dataset.add);
  const consult = event.target.closest("[data-consult]"); if (consult) { $("#consult-product").value = consult.dataset.consult; showView("consult"); }
  const qty = event.target.closest("[data-qty]");
  if (qty) {
    const item = state.cart.find(i => i.product_id === Number(qty.dataset.qty));
    if (item) {
      item.qty = Math.max(1, Math.min(99, item.qty + Number(qty.dataset.delta)));
      saveCart();
      renderCart();
      const control = $(`[data-qty="${item.product_id}"][data-delta="${qty.dataset.delta}"]`);
      (control.disabled ? $(`[data-qty="${item.product_id}"]:enabled`) : control).focus({ preventScroll: true });
    }
  }
  const remove = event.target.closest("[data-remove]");
  if (remove) {
    const position = $$("[data-remove]").indexOf(remove);
    state.cart = state.cart.filter(i => i.product_id !== Number(remove.dataset.remove));
    saveCart();
    renderCart();
    const remaining = $$("[data-remove]");
    (remaining[Math.min(position, remaining.length - 1)] || $("#cart-items-title")).focus();
  }
  const sub = event.target.closest("[data-panel]"); if (sub) showPanel(sub.dataset.panel);
  const copy = event.target.closest("[data-copy]"); if (copy) { try { await navigator.clipboard.writeText(copy.dataset.copy); toast("Đã sao chép mã"); } catch { toast(`Mã: ${copy.dataset.copy}`); } }
});

$(".menu-toggle").addEventListener("click", e => { const open = $("#main-nav").classList.toggle("open"); e.currentTarget.setAttribute("aria-expanded", String(open)); });
$(".subtabs").addEventListener("keydown", event => {
  const tabs = $$(".subtab");
  const current = tabs.indexOf(event.target);
  if (current < 0 || !["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) return;
  event.preventDefault();
  const index = event.key === "Home" ? 0 : event.key === "End" ? tabs.length - 1
    : (current + (event.key === "ArrowRight" ? 1 : -1) + tabs.length) % tabs.length;
  showPanel(tabs[index].dataset.panel);
  tabs[index].focus();
});
function showSearchResults() {
  if (!$("#view-products").classList.contains("active")) showView("products", false);
  renderProducts();
  $("#catalog").scrollIntoView({block: "start"});
}
$("#product-search").addEventListener("input", showSearchResults);
$("#product-search").addEventListener("keydown", event => {
  if (event.key === "Enter" && !event.isComposing) showSearchResults();
});
$("#stock-only").addEventListener("change", renderProducts);
$("#product-sort").addEventListener("change", renderProducts);
$("#consult-product").addEventListener("change", e => { const p = state.products.find(p => String(p.id) === e.target.value); if (p && !$("#consult-form textarea").value) $("#consult-form textarea").value = `Tôi muốn được tư vấn về ${p.name}.`; });
$("#ticket-product").addEventListener("change", e => { const p = state.products.find(p => String(p.id) === e.target.value); if (p) $("#ticket-form [name=ten_thiet_bi]").value = p.name; });

$("#consult-form").addEventListener("submit", event => {
  event.preventDefault();
  const form = event.currentTarget;
  submit(form, "create_lead", data => ({
    ...data,
    product_id: Number(data.product_id) || null,
    product_name: state.products.find(p => String(p.id) === data.product_id)?.name || "Nhu cầu mua hàng"
  }), result => {
    const routed = result.data.routed_to === "helpdesk" || result.data.ticket_ref;
    const code = routed ? `#${result.data.ticket_ref}` : `OPP #${result.data.record_id}`;
    message(form, `${result.message} · ${code}`, "success", code);
    const { team_label, is_existing_customer, ai_used, ai_category, ai_summary, idempotent_hit } = result.data;
    const details = [];
    if (team_label) details.push(team_label);
    if (!routed && !idempotent_hit && typeof is_existing_customer === "boolean") {
      details.push(is_existing_customer ? "Đã gắn hồ sơ khách hàng hiện có." : "Đã tạo hồ sơ khách hàng mới.");
    }
    if (ai_used) details.push(`Phân loại Gemini · ${ai_category}${ai_summary ? ` — ${ai_summary}` : ""}`);
    if (details.length) {
      const summary = document.createElement("p");
      summary.className = "result-detail";
      summary.textContent = details.join(" · ");
      $(".form-message", form).append(summary);
    }
    form.reset();
  });
});
$("#order-form").addEventListener("submit", async event => {
  event.preventDefault();
  const form = event.currentTarget;
  if (form.elements.payment.value === "test" && !signedIn) {
    $("#shop-account").showModal();
    $("[data-auth-status]").textContent = "Đăng nhập để thanh toán thử và lưu báo giá theo tài khoản.";
    return;
  }
  if (signedIn && (cartBusy || !serverCart)) {
    message(form, "Vui lòng chờ đồng bộ giỏ hàng hoặc tải lại trang.", "error");
    return;
  }
  if (!state.cart.length) {
    message(form, "Giỏ hàng đang trống.", "error");
    return;
  }
  if (signedIn) {
    if (!validateForm(form)) return;
    cartBusy = true;
    const button = $(".submit-btn",form);
    button.disabled = true;
    try {
      const result = await shopRequest("checkout",{...formData(form),token:serverCart.token,revision:serverCart.revision});
      useServerCart(result.cart);
      const receipt = result.receipt;
      const title = receipt.payment === "test" ? "Thanh toán thử thành công · Thực thu 0 ₫." : "Đã gửi yêu cầu COD.";
      message(form,`${title} Báo giá ${receipt.reference} · ${money(receipt.total)}`,"success",receipt.reference);
      $("#cart-sync").textContent = "";
    } catch (error) { message(form,error.message,"error"); }
    finally { cartBusy = false; button.disabled = false; }
    return;
  }
  const items = state.cart.map(({ product_id, qty }) => ({ product_id, qty }));
  submit(form, "create_order", data => ({ ...data, items }), result => {
    message(form, `${result.message} Tổng báo giá: ${money(result.data.amount_total)}.`, "success", result.data.order_name);
    for (const item of state.cart) {
      item.qty -= items.find(sent => sent.product_id === item.product_id)?.qty || 0;
    }
    state.cart = state.cart.filter(item => item.qty > 0);
    saveCart();
    renderCart();
    form.reset();
  });
});
$("#ticket-form").addEventListener("submit", event => {
  event.preventDefault();
  const form = event.currentTarget;
  submit(form, "create_ticket", data => ({ ...data, product_id: Number(data.product_id) || null }), result => {
    message(form, result.message, "success", `#${result.data.ticket_ref}`);
    form.reset();
  });
});
$("#lookup-form").addEventListener("submit", event => {
  event.preventDefault();
  const form = event.currentTarget;
  if ($(".submit-btn", form).disabled) return;
  $("#ticket-result").replaceChildren();
  submit(form, "check_ticket", ({ phone }) => ({ phone }), result => {
    message(form, result.message, "success");
    $("#ticket-result").innerHTML = result.data.tickets.map(renderTicket).join("");
  });
});

showView("products", false);
showPanel("ticket-create");
updateCartCount();
loadProducts();
setInterval(() => { if (document.visibilityState === "visible" && $("#view-products").classList.contains("active")) loadProducts(); }, 60000);
document.addEventListener("visibilitychange", () => { if (!document.hidden) loadProducts(); });

if (shop) {
  const dialog = $("#shop-account");
  const form = $("#account-form");
  const status = $("[data-auth-status]");
  const accountButton = $("[data-account]");
  const payment = $("#order-form").elements.payment;
  let mode = "login";
  function authMode(next) {
    mode = next;
    const registering = next === "register";
    for (const label of $$("[data-register]", form)) {
      label.hidden = !registering;
      label.querySelector("input").required = registering;
      label.querySelector("input").disabled = !registering;
    }
    for (const button of $$("[data-auth]",form)) button.setAttribute("aria-pressed",String(button.dataset.auth === mode));
    form.elements.password.autocomplete = registering ? "new-password" : "current-password";
    form.elements.password.minLength = registering ? 8 : 1;
    form.querySelector("[type=submit]").textContent = registering ? "Tạo tài khoản" : "Đăng nhập";
    status.textContent = "";
  }
  accountButton.hidden = false;
  accountButton.textContent = signedIn ? "Tài khoản" : "Đăng nhập";
  accountButton.onclick = () => dialog.showModal();
  $("[data-password-reset]").href = shop.reset;
  $("[data-logout]").href = shop.logout;
  $("[data-profile]").hidden = !signedIn;
  form.hidden = signedIn;
  payment.querySelector('[value=test]').hidden = false;
  payment.onchange = () => { $("#order-form .submit-btn").textContent = payment.value === "test" ? "Thanh toán thử" : "Đặt hàng COD"; };
  authMode("login");
  for (const button of $$("[data-auth]",form)) button.onclick = () => authMode(button.dataset.auth);
  form.onsubmit = async event => {
    event.preventDefault();
    const button = form.querySelector("[type=submit]");
    if (button.disabled) return;
    button.disabled = true;
    try {
      const result = await shopRequest(mode,formData(form));
      if (result.reload) {
        if (loadCart().length) sessionStorage.setItem("cps-transfer", crypto.randomUUID());
        if ($("#view-cart").classList.contains("active")) sessionStorage.setItem("cps-checkout", payment.value);
        location.reload();
      } else {
        authMode("login");
        form.elements.password.value = "";
        status.textContent = result.message;
        form.elements.password.focus();
      }
    } catch (error) { status.textContent = error.message; }
    finally { button.disabled = false; }
  };
  if (signedIn) (async () => {
    try {
      const profile = await shopRequest("account");
      useServerCart(profile.cart);
      $("[data-profile-name]").textContent = profile.name;
      $("[data-profile-email]").textContent = profile.email;
      const fields = $("#order-form").elements;
      fields.customer_name.value = profile.name;
      fields.email.value = profile.email;
      fields.phone.value = profile.phone;
      const transfer = sessionStorage.getItem("cps-transfer");
      if (transfer && loadCart().length) {
        const merged = await shopRequest("merge",{token:serverCart.token, revision:serverCart.revision, transfer, items:loadCart()});
        useServerCart(merged.cart);
        localStorage.removeItem("cellphones-cart");
      }
      sessionStorage.removeItem("cps-transfer");
      const checkout = sessionStorage.getItem("cps-checkout");
      if (checkout) {
        payment.value = checkout;
        payment.onchange();
        sessionStorage.removeItem("cps-checkout");
        showView("cart");
      }
    } catch (error) { status.textContent = error.message; $("#cart-sync").textContent = error.message; toast(error.message); }
    finally { cartBusy = false; }
  })();
}
