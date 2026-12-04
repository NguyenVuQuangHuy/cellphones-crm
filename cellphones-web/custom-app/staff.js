// Render Odoo text as text nodes: document names may contain HTML characters.
function cpsImeiDetails(value) {
  if (value === null || value === false || value === "") return document.createTextNode("Chưa xác định");
  if (typeof value !== "object") return document.createTextNode(String(value));
  if (Array.isArray(value)) {
    if (!value.length) return document.createTextNode("Chưa có");
    if (value.length === 2 && typeof value[0] === "number" && typeof value[1] === "string") {
      return document.createTextNode(value[1] + " (#" + value[0] + ")");
    }
    const list = document.createElement("ul");
    value.forEach(row => {
      const item = document.createElement("li");
      item.append(cpsImeiDetails(row));
      list.append(item);
    });
    return list;
  }
  const list = document.createElement("dl");
  const labels = {imei:"IMEI",branch_code:"Nơi giao",purchase_date:"Ngày mua",warranty_start:"Bắt đầu",
    warranty_end:"Hết hạn",odoo_picking_id:"ID phiếu giao",odoo_order_id:"ID đơn bán",odoo_lot_id:"ID serial",
    odoo_product_id:"ID biến thể",picking_id:"Phiếu giao",product_id:"Biến thể",lot_id:"Serial",date:"Ngày",
    name:"Chứng từ",create_date:"Ngày tạo",stage_id:"Giai đoạn",location_id:"Vị trí",ticket_ref:"Mã phiếu",
    x_studio_cua_hang_tiep_nhan:"Nơi tiếp nhận",state:"Trạng thái"};
  for (const [key, field] of Object.entries(value)) {
    const label = document.createElement("dt"), content = document.createElement("dd");
    label.textContent = labels[key] || key;
    if (/^(stock\.picking|sale\.order) #\d+$/.test(key) && typeof field === "string" && field.startsWith("https://")) {
      const link = document.createElement("a");
      link.href = field;
      link.textContent = "Mở trên Odoo";
      content.append(link);
    } else content.append(cpsImeiDetails(field));
    list.append(label, content);
  }
  return list;
}

// Keep model text inert while formatting emphasis, inline code and list markers.
function cpsImeiAnswer(text) {
  const fragment = document.createDocumentFragment();
  for (const part of text.replace(/^[-*] /gm, "• ").split(/(\*\*[^*\n]+\*\*|`[^`\n]+`)/g)) {
    if (part.startsWith("**") && part.endsWith("**") && part.length > 4) {
      const bold = document.createElement("strong");
      bold.textContent = part.slice(2, -2);
      fragment.append(bold);
    } else if (part.startsWith("`") && part.endsWith("`") && part.length > 2) {
      const code = document.createElement("code");
      code.textContent = part.slice(1, -1);
      fragment.append(code);
    } else fragment.append(part);
  }
  return fragment;
}

document.querySelectorAll(".cps-imei").forEach(portal => {
  const find = selector => portal.querySelector(selector);
  const input = find("[data-filter]");
  const previous = find("[data-prev]");
  const next = find("[data-next]");
  const detail = find("[data-detail]");
  const thread = find(".imei-thread");
  const chat = find("[data-chat]");
  let selected;
  const history = [];
  let page = 1;
  let listVersion = 0;
  let renderedList = "";
  let listPending = false;
  let detailVersion = 0;
  let timer;

  async function request(route, data) {
    const url = new URL(portal.dataset.rest);
    if (url.searchParams.has("rest_route")) {
      url.searchParams.set("rest_route", "/cellphones/v1/" + route);
    } else {
      url.pathname = url.pathname.replace(/\/?$/, "/") + route;
    }
    const response = await fetch(url, {
      method: "POST",
      headers: {"Content-Type": "application/json", "X-WP-Nonce": portal.dataset.nonce},
      body: JSON.stringify(data)
    });
    const packet = await response.json();
    if (!response.ok || !packet.ok) {
      throw new Error(packet.message || "Không tải được dữ liệu.");
    }
    return packet.data;
  }

  function closeDetail() {
    detailVersion++;
    find(".imei-detail").hidden = true;
    detail.replaceChildren();
    selected?.closest("tr").classList.remove("is-selected");
    selected = null;
  }

  find("[data-close]").onclick = () => {
    selected?.focus();
    closeDetail();
  };

  async function openDevice(imei, button) {
    closeDetail();
    const version = ++detailVersion;
    selected = button;
    button.closest("tr").classList.add("is-selected");
    find(".imei-detail").hidden = false;
    detail.textContent = "Đang đọc hồ sơ…";
    find("[data-close]").focus();
    try {
      const data = await request("staff/imei/lookup", {imei});
      if (version === detailVersion) detail.replaceChildren(cpsImeiDetails(data));
    } catch (error) {
      if (version === detailVersion) detail.textContent = error.message;
    }
  }

  async function loadList(background = false) {
    if (background && (listPending || !find(".imei-detail").hidden || portal.querySelector("tbody :focus"))) return;
    const version = ++listVersion;
    const body = find("tbody");
    listPending = true;
    if (!background) {
      previous.disabled = next.disabled = true;
      find("[data-list-status]").textContent = "Đang tải hồ sơ…";
    }
    try {
      const data = await request("staff/imei/records", {page, search: input.value});
      if (version !== listVersion) return;
      const snapshot = JSON.stringify([page, input.value, data]);
      if (background && (snapshot === renderedList || !find(".imei-detail").hidden || portal.querySelector("tbody :focus"))) return;
      renderedList = snapshot;
      body.replaceChildren();
      for (const record of data.rows) {
        const row = body.insertRow();
        const button = document.createElement("button");
        button.className = "imei-link";
        button.textContent = record.imei;
        button.addEventListener("click", () => openDevice(record.imei, button));
        row.insertCell().append(button);
        for (const field of ["branch_code", "purchase_date", "warranty_end"]) {
          row.insertCell().textContent = record[field] || "—";
        }
      }
      find("[data-list-status]").textContent = data.rows.length ? `${data.rows.length} hồ sơ trên trang` :
        (input.value ? "Không tìm thấy mã máy phù hợp." : "Chưa có hồ sơ bảo hành.");
      next.disabled = !data.has_next;
    } catch (error) {
      if (version !== listVersion) return;
      if (!background) {
        renderedList = "";
        body.replaceChildren();
        find("[data-list-status]").textContent = error.message;
      }
    } finally {
      if (version === listVersion) listPending = false;
    }
    find("[data-page]").textContent = "Trang " + page;
    previous.disabled = page === 1;
  }

  function changePage(number) {
    page = number;
    closeDetail();
    loadList();
  }
  input.addEventListener("input", () => {
    listVersion++;
    detailVersion++;
    clearTimeout(timer);
    timer = setTimeout(() => changePage(1), 200);
  });
  previous.onclick = () => changePage(page - 1);
  next.onclick = () => changePage(page + 1);
  loadList();
  const refreshList = () => { if (!document.hidden) loadList(true); };
  setInterval(refreshList, 30000);
  document.addEventListener("visibilitychange", refreshList);

  function bubble(role, message) {
    const item = document.createElement("p");
    item.className = "imei-bubble " + role;
    item.textContent = message;
    thread.append(item);
    thread.scrollTop = thread.scrollHeight;
    return item;
  }

  find(".imei-starters").addEventListener("click", event => {
    const prompt = event.target.closest("[data-prompt]");
    if (!prompt) return;
    chat.elements.message.value = prompt.textContent.trim();
    chat.elements.message.focus();
    chat.requestSubmit();
  });
  chat.elements.message.addEventListener("keydown", event => {
    if (event.key === "Enter" && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      if (!chat.querySelector("button").disabled) chat.requestSubmit();
    }
  });
  chat.addEventListener("submit", async event => {
    event.preventDefault();
    const form = event.currentTarget;
    const message = form.elements.message.value.trim();
    const send = form.querySelector("button");
    if (!message || send.disabled) return;
    send.disabled = true;
    find(".imei-starters").hidden = true;
    form.elements.message.value = "";
    bubble("user", message);
    const reply = bubble("assistant", "Đang trả lời…");
    try {
      const data = await request("staff/copilot/chat", {message, history});
      const answer = data["Trả lời"];
      reply.replaceChildren(cpsImeiAnswer(answer));
      history.push({role: "user", text: message}, {role: "model", text: answer});
      if (history.length > 24) history.splice(0, history.length - 24);
    } catch (error) {
      reply.classList.add("error");
      reply.textContent = error.message;
      if (!form.elements.message.value) form.elements.message.value = message;
    } finally {
      send.disabled = false;
      thread.scrollTop = thread.scrollHeight;
    }
  });
});
