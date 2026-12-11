/* Brainy en la web (como en la app, mobile/lib/features/pet): la mascota que aprende lo que tú aprendes.
   - Hoy: su tarjeta; con «Modo Brainy» la pantalla de Hoy ES la mascota (charla, corazones, «Ejercicios para Brainy»).
   - Pantalla de Brainy: etapa, cuidados, su cerebro (zonas) y su historia.
   - Nacimiento (una vez): animación, «¿Cómo me quieres llamar?» y el color.
   - Ajustes → Brainy: Modo Brainy, nombre y color.
   El dibujo y las animaciones están en pet-draw.js (W2WPetDraw). Si no cargara, sale un 🧠 y todo lo demás funciona.
   - Hablar con Brainy: micro + charla debajo; Brainy contesta en su globo y en voz alta (POST /pet/talk). Hablar la cuida.
   API: GET /pet, PUT /pet/name {name|null}, PUT /pet/color {color|null}, POST /pet/{feed|play|clean|medicine} → {go},
        POST /pet/talk {messages, session_id} → {reply, feedback, mistakes, left, pet} (429 = Brainy cansado),
        POST /experiments/brainy {mode, changed, opened?} (solo si el servidor propone un modo: brainy_default de /me).
   - Enséñale una palabra (6b, solo en Modo Brainy): GET /pet/teach → {word}, POST /pet/teach {word_id, audio}
        → {heard, result, understood, say, word{definition, translation}, next, pet}. El audio solo lo oye el Whisper
        del servidor (nunca el reconocimiento del navegador). DELETE /pet/memory = «Olvidar todo» (Ajustes).
   Sin atributos de evento en el HTML (CSP): los botones llevan data-pet="…" y aquí se escuchan. */
"use strict";
const pet = { data: null, loaded: false, thanks: null, figs: [], birth: null, busy: null, msg: "", sent: null, naming: false,
  talk: { msgs: [], busy: "", session: null, status: "", left: null }, teach: null, homeEl: null };

// ---------- textos (los mismos que la app) ----------
const PET_STAGE = { spark: "Chispa", sprout: "Brote", curious: "Aprendiz", chatty: "Voz", wise: "Mente brillante" };
const petStageName = key => PET_STAGE[key] || "Etapa";
const PET_REGIONS = [["words", "Palabras que conoce", "#E6A64A"], ["memory", "Palabras que recuerda bien", "#7C9CFF"], ["path", "Unidades del Camino", "#4AC487"], ["habit", "Días seguidos", "#F07A9A"]];
const PET_NEEDS = [["food", "Comida", "#E6A64A"], ["joy", "Ánimo", "#F07A9A"], ["clean", "Limpieza", "#7C9CFF"], ["health", "Salud", "#4AC487"]];
const PET_ACTIONS = [["feed", "🍎", "Comer", "Palabras nuevas"], ["play", "🎧", "Jugar", "Oído"], ["clean", "🧽", "Limpiar", "Repasos de hoy"], ["medicine", "💊", "Medicina", "Un sonido"]];
const PET_NOTHING = { feed: "Hoy ya no quedan palabras para Brainy. Prueba a jugar.", clean: "Todo limpio: no hay repasos pendientes." };
const PET_MOOD = {
  hibernating: "Brainy está hibernando. Haz cualquier ejercicio y despierta.", asleep: "Brainy duerme. Si estudias ahora, mañana lo nota.",
  sick: "Brainy no se siente bien. Su medicina es practicar un sonido.", hungry: "Brainy tiene hambre de palabras.",
  messy: "Hay repasos pendientes por ordenar.", bored: "Brainy quiere jugar.", happy: "Brainy está feliz.",
};
// Lo que dice, siempre en inglés muy fácil (leerlo también es practicar).
const PET_BUBBLE = { hibernating: "Zzz…", asleep: "Zzz…", sick: "I feel sick.", hungry: "I'm hungry!", messy: "What a mess!", bored: "Let's play!", happy: "I'm happy!" };
const PET_THANKS = { feed: "Yum! Thank you!", play: "That was fun!", clean: "So clean!", medicine: "I feel better!" };
const PET_FORM = { talker: "Parlanchina", listener: "Orejona", scholar: "Sabia", balanced: "Equilibrada" };
const PET_COLOR_NAMES = { null: "Neutro", blue: "Azul", purple: "Morado", pink: "Rosa", coral: "Coral", orange: "Naranja", green: "Verde", teal: "Turquesa" };

// ---------- datos ----------
async function petLoad() {
  try { const j = await api("/pet"); pet.data = j && j.stage && j.regions ? j : null; } catch (e) { pet.data = null; }
  pet.loaded = true;
  return pet.data;
}
const petCare = () => pet.data && pet.data.care && pet.data.care.needs ? pet.data.care : null;
function petRegion(k) { const r = pet.data && pet.data.regions && pet.data.regions[k] || {}; return { count: r.count || 0, target: r.target || 0, level: Math.max(0, Math.min(1, r.level || 0)) }; }

// ---------- Modo Brainy (se guarda en el navegador; sin tocarlo, lo que proponga el servidor) ----------
function petModeStored() { try { const v = localStorage.getItem("wtw_brainy_mode"); return v === "1" || v === "0" ? v : null; } catch (e) { return null; } }
function petModeOn() { const v = petModeStored(); return v ? v === "1" : !!(profile && profile.brainy_default); }
function petSetMode(on) { try { localStorage.setItem("wtw_brainy_mode", on ? "1" : "0"); } catch (e) {} petReport(); }
/** Experimento A/B: solo si el servidor propone un modo. No repite lo mismo; si falla, se ignora. */
async function petReport(opened) {
  if (!profile || profile.brainy_default == null) return;
  const body = { mode: petModeOn(), changed: petModeStored() !== null };
  const key = body.mode + "|" + body.changed;
  if (!opened && pet.sent === key) return;
  try { await api("/experiments/brainy", { method: "POST", body: opened ? Object.assign(body, { opened: true }) : body }); if (!opened) pet.sent = key; } catch (e) {}
}

// ---------- dibujo ----------
/** Un hueco para la figura: <canvas data-petfig="tamaño">. petMountAll() lo dibuja. */
const petFig = (size, cls) => `<canvas class="pet-fig ${cls || ""}" data-petfig="${size}" style="width:${size}px;height:${size}px" role="img" aria-label="${esc((pet.data && pet.data.name) || "Brainy")}"></canvas>`;
function petMountAll(root) {
  pet.figs = pet.figs.filter(f => { if (f.canvas.isConnected) return true; try { f.ctl.destroy(); } catch (e) {} return false; });
  (root || document).querySelectorAll("canvas[data-petfig]").forEach(c => {
    if (c.dataset.mounted || !pet.data) return;
    c.dataset.mounted = "1";
    const size = +c.dataset.petfig;
    if (!window.W2WPetDraw) { c.replaceWith(Object.assign(document.createElement("span"), { className: "pet-emoji", textContent: "🧠", style: `font-size:${Math.round(size * 0.6)}px` })); return; }
    try { pet.figs.push({ canvas: c, ctl: W2WPetDraw.mount(c, pet.data, { size, fit: size < 120 }) }); } catch (e) { console.error(e); }
  });
}
function petRefreshFigs() { pet.figs.forEach(f => { try { f.ctl.update(pet.data); } catch (e) {} }); }

function petHearts(count, max, color, label) {
  const s = 18, path = "M9 16.6C-1.4 9.8 1.8 -1.8 9 5c7.2-6.8 10.4 4.8 0 11.6z";
  return `<span class="pet-hearts" role="img" aria-label="${esc(label)}: ${count} de ${max}">${Array.from({ length: max }, (_, i) =>
    `<svg width="${s}" height="${s}" viewBox="0 0 18 18" aria-hidden="true"><path d="${path}" fill="${i < count ? color : "var(--line)"}"/></svg>`).join("")}</span>`;
}
function petWithBubble(size) {
  const c = petCare(), text = pet.thanks ? PET_THANKS[pet.thanks] : (c ? PET_BUBBLE[c.mood] : null);
  return `<div class="pet-stage" style="width:${Math.round(size * 1.25)}px;height:${size}px">${petFig(size)}${text ? `<span class="pet-bubble" lang="en">${esc(text)}</span>` : ""}</div>`;
}
/** Cómo está y sus cuatro barras de corazones (sin botones: cuidarla es estudiar y hablar con ella). */
function petNeeds() {
  const c = petCare(); if (!c) return "";
  const max = (c.needs.food && c.needs.food.max) || 4;
  return `<div class="pet-panel">
    <b>${esc(PET_MOOD[c.mood] || "Brainy está bien.")}</b>
    <p class="note">Cuidarla es estudiar: háblale o haz tu sesión.</p>
    ${PET_NEEDS.map(([k, label, color]) => `<div class="pet-need"><span>${esc(label)}</span>${petHearts(Math.max(0, Math.min(max, (c.needs[k] || {}).hearts ?? max)), max, color, label)}</div>`).join("")}
  </div>`;
}
/** El ejercicio que más le hace falta ahora (uno solo; la sesión del día ya hace lo demás). */
function petNeededAction() {
  const c = petCare() || {};
  return c.sick ? "medicine" : c.mood === "messy" ? "clean" : c.mood === "bored" ? "play" : "feed";
}
/** Brainy en grande con lo que dice, el micro y la charla debajo, sus corazones y un enlace a sus ejercicios.
    Con un servidor sin charla, sale su globo de siempre. */
function petRoom(size) {
  const talk = pet.data && pet.data.talk;
  return `${talk ? `<div class="pet-talk-say" data-pettalk="say" lang="en" aria-live="polite">${petSayHTML()}</div><div class="pet-stage">${petFig(size)}</div>` : petWithBubble(size)}
    ${talk ? `<div class="pet-talk" data-pettalk="box">${petTalkHTML()}</div>` : ""}
    <div data-pettalk="needs">${petNeeds()}</div>
    <button type="button" class="linkish" data-pet="act" data-act="${petNeededAction()}"${pet.busy ? " disabled" : ""}>Ejercicios para Brainy</button>
    ${pet.msg ? `<p class="note pet-c" aria-live="polite">${esc(pet.msg)}</p>` : ""}`;
}

// ---------- hablar con Brainy ----------
function petOpener() { return (pet.data && pet.data.talk && pet.data.talk.opener) || "Hi! How is your day going?"; }
function petSayHTML() {
  const t = pet.talk;
  if (t.busy === "think") return `<span class="pet-dots" role="img" aria-label="Brainy está pensando"><i></i><i></i><i></i></span>`;
  const last = [...t.msgs].reverse().find(m => m.role === "assistant");
  return esc(last ? last.content : petOpener());
}
function petTalkLeft() { const t = pet.talk; return t.left != null ? t.left : ((pet.data && pet.data.talk && pet.data.talk.left) ?? 0); }
function petTalkHTML() {
  const t = pet.talk;
  const status = { start: "Preparando…", listen: "Te escucho… toca otra vez para terminar", check: "Entendiendo lo que dijiste…", think: "Brainy está pensando…", speak: "Brainy está hablando…" }[t.busy] || t.status;
  const tired = petTalkLeft() <= 0 && !t.busy;
  return `<button type="button" class="pet-mic${t.busy === "listen" ? " on" : ""}" data-pet="talk"${tired || (t.busy && t.busy !== "listen") ? " disabled" : ""}
      aria-label="${t.busy === "listen" ? "Terminar de hablar" : "Hablar con Brainy"}"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button>
    <p class="note pet-c" aria-live="polite">${esc(tired ? "Brainy está cansado, vuelve mañana." : status || "Toca el micro y háblale en inglés.")}</p>
    <div class="pet-chat">${t.msgs.map(m => m.role === "user"
      ? `<div class="pet-msg me"><span lang="en">${esc(m.content)}</span>${m.feedback ? `<small class="note">${esc(m.feedback)}</small>` : ""}${(m.fixes || []).map(f => `<small class="pet-fix" lang="en">${esc(f.said)} → <b>${esc(f.correct)}</b></small>`).join("")}</div>`
      : `<div class="pet-msg" lang="en">${esc(m.content)}</div>`).join("")}</div>`;
}
function petTalkRender() {
  document.querySelectorAll('[data-pettalk="say"]').forEach(el => { el.innerHTML = petSayHTML(); });
  document.querySelectorAll('[data-pettalk="box"]').forEach(el => { el.innerHTML = petTalkHTML(); });
}
/** Los corazones se ven subir al momento (sin volver a dibujar a Brainy). */
function petRefreshNeeds() { document.querySelectorAll('[data-pettalk="needs"]').forEach(el => { el.innerHTML = petNeeds(); }); }
function petSayAloud(text) {
  if (typeof useTts === "function" && useTts()) return playTts(text, "en", false).catch(() => typeof spSayBrowser === "function" ? spSayBrowser(text) : null);
  return typeof spSayBrowser === "function" ? spSayBrowser(text) : Promise.resolve();
}
/** Un turno: grabar (o el reconocimiento del navegador) → texto → Brainy contesta en su globo y en voz alta. */
async function petTalk() {
  const t = pet.talk;
  if (t.busy === "listen") { if (typeof stopRecording === "function") stopRecording(); return; }
  if (t.busy || petTalkLeft() <= 0) return;
  unlockAudio();
  if (!cfg.pronunciation && !SR) { t.status = "Para hablar hace falta el reconocimiento de voz: en el ordenador funciona con Google Chrome."; return petTalkRender(); }
  t.status = "";
  try {
    if (!t.session) { t.busy = "start"; petTalkRender(); t.session = (await api("/speaking/sessions", { method: "POST", body: { scenario: "brainy" } })).id; }
    t.busy = "listen"; petTalkRender();
    let r;
    if (cfg.pronunciation) {
      const wav = await recordWav(30000, null, 2.0);
      if (!wav.heard) { t.busy = ""; t.status = "No te oí. Toca el micro y habla."; return petTalkRender(); }
      t.busy = "check"; petTalkRender();
      const fd = new FormData(); fd.append("audio", wav, "voz.wav");
      r = await api(`/speaking/sessions/${t.session}/turns`, { method: "POST", body: fd });
    } else {
      const t0 = Date.now(); let alts = [];
      try { alts = await browserListen(); } catch (e) { if (!/No oí/.test(e.message)) throw e; }
      const text = (alts[0] || "").trim();
      if (!text) { t.busy = ""; t.status = "No te oí. Toca el micro y habla."; return petTalkRender(); }
      t.busy = "check"; petTalkRender();
      r = await api(`/speaking/sessions/${t.session}/turns`, { method: "POST", body: { text, ms: Math.min(60000, Math.max(0, Date.now() - t0 - 800)) } });
    }
    const said = String((r && r.text) || "").trim();
    if (!said) { t.busy = ""; t.status = "No te entendí. Prueba otra vez."; return petTalkRender(); }
    t.msgs.push({ role: "user", content: said.slice(0, 500) });
    t.busy = "think"; petTalkRender();
    // Brainy's opening line goes first; the server only answers a student turn (max 20 messages).
    const msgs = [{ role: "assistant", content: petOpener() }, ...t.msgs].slice(-20).map(({ role, content }) => ({ role, content }));
    let j;
    try { j = await api("/pet/talk", { method: "POST", body: { messages: msgs, session_id: t.session } }); }
    catch (e) { t.msgs.pop(); if (e.status === 429) t.left = 0; throw e; }
    const me = t.msgs[t.msgs.length - 1]; me.feedback = j.feedback; me.fixes = j.mistakes || [];
    t.msgs.push({ role: "assistant", content: j.reply });
    t.left = j.left;
    if (j.pet && j.pet.stage) { pet.data = j.pet; petRefreshFigs(); petRefreshNeeds(); }
    t.busy = "speak"; petTalkRender();
    await petSayAloud(j.reply);
  } catch (e) { t.status = e.message; }
  t.busy = ""; petTalkRender();
}
/** Al salir de la pantalla: se cierra la charla (cuenta como minutos hablados) y la próxima empieza de cero. */
function petTalkLeave() {
  petTeachEnd(false);
  const t = pet.talk;
  if (t.busy === "listen" && typeof stopRecording === "function") stopRecording();
  if (t.session && t.msgs.length) api(`/speaking/sessions/${t.session}/finish`, { method: "POST" }).catch(() => {});
  pet.talk = { msgs: [], busy: "", session: null, status: "", left: t.left };
}

// ---------- Hoy: tarjeta y Modo Brainy ----------
/** La tarjeta de Brainy en Hoy (si no hay mascota, no ocupa sitio). */
function petTodayCard() {
  const p = pet.data; if (!p) return "";
  const words = petRegion("words").count, prog = Math.round(Math.max(0, Math.min(1, p.stage.progress || 0)) * 100);
  return `<button type="button" class="td-link pet-card" data-pet="open">${petFig(72)}
    <span style="flex:1;display:grid;gap:4px"><small class="note">${esc(p.name)} · ${esc(petStageName(p.stage.key))}</small>
    <b>${words === 0 ? "Enséñale tu primera palabra" : `Ya sabe ${words} ${words === 1 ? "palabra" : "palabras"} gracias a ti`}</b>
    <span class="sp-bar"><i style="width:${prog}%"></i></span></span></button>`;
}
/** Con Modo Brainy, Hoy es la mascota. Devuelve true si la dibujó (y Hoy no dibuja lo de siempre). */
function petHomeRender(el) {
  if (!petModeOn() || !petCare() || td.classic) return false;
  const p = pet.data;
  pet.homeEl = el;
  if (pet.teach) { el.innerHTML = `<div class="pet-home">${petTeachHTML()}</div>`; petMountAll(el); return true; }
  const due = p.teach && p.teach.available ? p.teach.due || 0 : 0;
  el.innerHTML = `<div class="pet-home">
    <p class="note pet-title">${esc(p.name)} · ${esc(petStageName(p.stage.key))}</p>
    ${petRoom(220)}
    ${due > 0 ? `<button type="button" class="pet-teach-go" data-pet="teach">Enséñale una palabra (${due})</button>` : ""}
    <button type="button" class="td-go pet-session" data-pet="session">Mi sesión de hoy</button>
    <button type="button" class="linkish" data-pet="classic">Ver Hoy completo</button>
    <button type="button" class="linkish" data-pet="open">Ver su cerebro y su historia</button></div>`;
  petMountAll(el);
  return true;
}

// ---------- Enséñale una palabra (6b) ----------
/** Brainy pregunta (en voz alta) qué significa una palabra que toca repasar, escucha sola y el servidor califica.
    Esa respuesta ES el repaso de la palabra. Mal → «no lo entendió» y la definición fácil. */
function petTeachHTML() {
  const t = pet.teach, r = t.result, w = t.word;
  const says = t.busy === "load" ? null : !w ? (t.taught ? "Thank you! I learned a lot today." : "I know all my words for today. Thank you!") : r ? r.say : w.question;
  const status = { load: "Preparando…", ask: "Brainy te pregunta…", listen: "Te escucho… toca otra vez para terminar", check: "Brainy está pensando…", speak: "" }[t.busy]
    ?? (t.status || (!w ? "No quedan palabras por repasar ahora. ¡Bien hecho!" : r ? (r.understood ? "¡Brainy lo entendió!" : "Brainy no lo entendió.") : "Toca el micro y explícale la palabra en inglés."));
  const canMic = w && !r && (t.busy === "" || t.busy === "listen");
  return `<p class="note pet-title">Enséñale una palabra</p>
    <div class="pet-talk-say" lang="en" aria-live="polite">${says == null ? `<span class="pet-dots" role="img" aria-label="Brainy está pensando"><i></i><i></i><i></i></span>` : esc(says)}</div>
    <div class="pet-stage">${petFig(180)}</div>
    ${w ? `<h2 class="pet-teach-word" lang="en">${esc(w.word)}</h2>` : ""}
    <div class="pet-talk">${w && !r ? `<button type="button" class="pet-mic${t.busy === "listen" ? " on" : ""}" data-pet="teach-mic"${canMic ? "" : " disabled"}
      aria-label="${t.busy === "listen" ? "Terminar de hablar" : "Explicarle la palabra"}"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button>` : ""}
    <p class="note pet-c" aria-live="polite">${esc(status)}</p></div>
    ${r ? `<div class="pet-msg me"><small class="note">Dijiste:</small><span lang="en">${esc(r.heard)}</span>
      ${!r.understood && r.word && r.word.definition ? `<small class="note">Qué significa:</small><b lang="en">${esc(r.word.definition)}</b>${r.word.translation ? `<small class="note">${esc(r.word.translation)}</small>` : ""}` : ""}</div>
      <button type="button" class="td-go" data-pet="teach-next"${t.busy ? " disabled" : ""}>${r.next ? "Otra palabra" : "Terminar"}</button>` : ""}
    ${!w && !t.busy ? `<button type="button" class="td-go" data-pet="teach-end">Volver con Brainy</button>` : ""}
    ${w && !r ? `<button type="button" class="linkish" data-pet="teach-end">Volver con Brainy</button>` : ""}`;
}
function petTeachRender() { if (pet.homeEl && document.body.contains(pet.homeEl)) petHomeRender(pet.homeEl); }
async function petTeachStart() {
  unlockAudio();
  pet.teach = { word: null, result: null, busy: "load", status: "", taught: 0 };
  petTeachRender();
  let w = null;
  try { w = (await api("/pet/teach")).word || null; } catch (e) { pet.teach.status = e.message; }
  await petTeachAsk(w);
}
async function petTeachAsk(w) {
  const t = pet.teach; if (!t) return;
  t.word = w; t.result = null; t.status = ""; t.busy = w ? "ask" : ""; petTeachRender();
  if (!w) return;
  try { await petSayAloud(w.question); } catch (e) {}
  if (pet.teach !== t) return;
  await petTeachListen();
}
async function petTeachListen() {
  const t = pet.teach; if (!t || !t.word) return;
  t.busy = "listen"; t.status = ""; petTeachRender();
  try {
    const wav = await recordWav(30000, null, 2.0);
    if (pet.teach !== t) return;
    if (!wav.heard) { t.busy = ""; t.status = "No te oí. Toca el micro y explícale la palabra."; return petTeachRender(); }
    t.busy = "check"; petTeachRender();
    const fd = new FormData(); fd.append("word_id", String(t.word.id)); fd.append("audio", wav, "voz.wav");
    let r;
    try { r = await api("/pet/teach", { method: "POST", body: fd }); }
    catch (e) { if (e.status === 422) { t.busy = ""; return petTeachStart(); } throw e; }
    if (pet.teach !== t) return;
    if (r.silent) { t.busy = ""; t.status = "No te entendí. Prueba otra vez."; return petTeachRender(); }
    t.result = r; t.taught++;
    if (r.pet && r.pet.stage) { pet.data = r.pet; petRefreshFigs(); }
    t.busy = "speak"; petTeachRender();
    await petSayAloud(r.say);
  } catch (e) { t.status = e.message; }
  if (pet.teach === t) { t.busy = ""; petTeachRender(); }
}
function petTeachMic() {
  const t = pet.teach; if (!t) return;
  if (t.busy === "listen") { if (typeof stopRecording === "function") stopRecording(); return; }
  if (!t.busy && t.word && !t.result) { unlockAudio(); petTeachListen(); }
}
/** Salir del ejercicio (o de la pantalla): se para el micro y Brainy vuelve a su sitio. */
function petTeachEnd(redraw = true) {
  const t = pet.teach; if (!t) return;
  if (t.busy === "listen" && typeof stopRecording === "function") stopRecording();
  pet.teach = null;
  if (redraw) { petTeachRender(); petLoad().then(petRerender).catch(() => {}); }
}

// ---------- pantalla de Brainy ----------
async function petOpen() {
  const el = $("petBody"); if (!el) return;
  if (!pet.data) el.innerHTML = '<p class="note">Cargando a Brainy…</p>';
  await petLoad();
  petRender();
  petReport(true);
}
function petRender() {
  const el = $("petBody"); if (!el) return;
  const p = pet.data;
  if (!p) { el.innerHTML = `<div class="kind"><span>Brainy</span></div><p class="note">Brainy está descansando. Vuelve en un rato.</p><button type="button" data-pet="back">Volver</button>`; return; }
  const c = petCare(), last = p.stage.next == null, toNext = last ? 0 : Math.max(0, p.stage.next - p.points);
  const lit = window.W2WPetDraw && W2WPetDraw.litCount ? W2WPetDraw.litCount(p) : null;
  const form = c && PET_FORM[c.form], leaning = c && PET_FORM[c.leaning];
  el.innerHTML = `<div class="kind"><span>Brainy</span><button type="button" class="linkish" data-pet="back">Volver</button></div>
    <div class="pet-page">
    ${c ? petRoom(240) : `<div class="pet-stage">${petFig(240)}</div>`}
    <h2 class="pet-stage-name">${esc(petStageName(p.stage.key))}</h2>
    <p class="note pet-c">Etapa ${(p.stage.index || 0) + 1} de ${p.stage.count || 5}</p>
    <span class="sp-bar pet-bar"><i style="width:${Math.round((p.stage.progress || 0) * 100)}%"></i></span>
    <p class="note pet-c">${last ? "Brainy ya llegó a su última etapa. Sigue encendiendo su cerebro." : `${toNext === 1 ? "Falta 1 punto" : `Faltan ${toNext} puntos`} para crecer`}</p>
    <div class="pet-panel"><b>Su cerebro</b>
      ${lit ? `<p class="note">${lit.lit} de ${lit.total} neuronas encendidas</p>` : ""}
      ${PET_REGIONS.map(([k, label, color]) => { const s = petRegion(k); return `<div class="pet-skill"><span><i style="background:${color}"></i>${esc(label)}</span><b>${s.count} / ${s.target}</b>
        <span class="sp-bar"><i style="width:${Math.round(s.level * 100)}%;background:${color}"></i></span></div>`; }).join("")}
    </div>
    ${c ? `<div class="pet-panel"><b>Su historia</b>
      <span>${c.days === 1 ? "La cuidaste 1 día" : `La cuidaste ${c.days || 0} días`}</span>
      <span class="note">${form ? `Su forma adulta: <b>${esc(form)}</b>` : leaning ? `De adulta va para: <b>${esc(leaning)}</b>` : "Su forma adulta depende de lo que más practiques: hablar, oír o palabras."}</span>
      ${(c.history || []).map(h => `<div class="pet-need"><span>${esc(petStageName(h.stage))}</span><span class="note">${esc(h.at)}</span></div>`).join("")}
    </div>` : ""}
    <p class="note pet-c">Brainy aprende lo que tú aprendes: cada palabra, cada unidad y cada día que estudias enciende sus neuronas.</p>
    <p class="note pet-c">Brainy siempre te espera: lo que ya sabe no se le olvida.</p></div>`;
  petMountAll(el);
}

// ---------- botones de cuidado ----------
/** Qué toca con cada botón si no se puede preguntar al servidor (la misma regla que él usa). */
function petLocalGo(a, plan) {
  if (a === "feed") return plan.new.length ? "new" : plan.reviews.length ? "reviews" : "";
  if (a === "play") return (plan.ear || []).length ? "ear" : "sound";
  if (a === "clean") return plan.reviews.length ? "reviews" : plan.mistakes.length ? "mistakes" : "";
  return "sound";
}
function petSteps(go, plan) {
  if (go === "new") return plan.new.map(c => ({ type: "new", card: c }));
  if (go === "reviews") return plan.reviews.map(c => ({ type: "review", card: c }));
  if (go === "ear") return (plan.ear || []).map(e => ({ type: "ear", item: e }));
  if (go === "mistakes") return plan.mistakes.length ? [{ type: "mistakes" }] : [];
  if (go === "sound") {
    const s = tdSound(plan), ph = s ? s.phoneme : ["θ", "v", "ɪ", "æ", "z"][new Date().getDate() % 5];
    return DRILLS[labKey(ph)] ? DRILLS[labKey(ph)].words.slice(0, 2).map(w => ({ type: "sound", phoneme: ph, word: w })) : [];
  }
  return [];
}
async function petAct(a) {
  if (pet.busy) return;
  pet.busy = a; pet.msg = ""; pet.thanks = null; petRerender();
  const name = (PET_ACTIONS.find(x => x[0] === a) || [])[2];
  let today = null, go = null;
  try { today = await api("/session/today"); td.data = today; } catch (e) {}
  try { const r = await api("/pet/" + a, { method: "POST" }); if (r && "go" in r) go = r.go; } catch (e) {}
  let steps = [];
  if (today) {
    steps = petSteps(go != null ? go : petLocalGo(a, today.plan), today.plan);
    // Lo que dijo el servidor ya no está en lo de hoy (datos de hace un rato): decide la web.
    if (!steps.length && go) steps = petSteps(petLocalGo(a, today.plan), today.plan);
  }
  pet.busy = null;
  if (!steps.length) { pet.msg = PET_NOTHING[a] || "Ahora no se puede. Inténtalo en un rato."; petRerender(); return; }
  const xp0 = today.xp.xp, from = currentTab;
  sessRun(steps, { title: name, onEnd: async () => {
    showTab(from === "pet" ? "pet" : "today");
    try { const after = await api("/session/today"); td.data = after; if (after.xp.xp > xp0) pet.thanks = a; } catch (e) {}
    await petLoad(); petRerender();
  } });
}
/** Vuelve a dibujar donde esté la mascota ahora. */
function petRerender() {
  if (currentTab === "pet") petRender();
  else if (currentTab === "today" && typeof tdRender === "function") tdRender();
}

// ---------- nacimiento ----------
function petMaybeBirth() {
  const p = pet.data;
  if (!p || p.welcomed !== false || pet.birth || sessionStorageGet("wtw_pet_birth_seen")) return;
  const box = document.createElement("div");
  box.className = "pet-birth"; box.setAttribute("role", "dialog"); box.setAttribute("aria-modal", "true"); box.setAttribute("aria-label", "Nace tu mascota");
  box.innerHTML = `<div class="pet-birth-anim" id="petBirthAnim"></div><div class="pet-birth-ui" id="petBirthUi" hidden></div>`;
  document.body.appendChild(box); document.body.style.overflow = "hidden";
  pet.birth = { box, step: "anim", name: null, color: p.color || null, msg: "", busy: false, ctl: null };
  const done = () => petBirthStep("name");
  if (window.W2WPetDraw && W2WPetDraw.birth) {
    try { pet.birth.ctl = W2WPetDraw.birth($("petBirthAnim"), p, { onDone: done, below: 16 }); } catch (e) { console.error(e); done(); }
  } else done();
}
function sessionStorageGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
function petBirthStep(step) {
  const b = pet.birth; if (!b) return;
  b.step = step;
  const ui = $("petBirthUi"); ui.hidden = false;
  const newborn = (pet.data.stage.index || 0) === 0 && petRegion("words").count === 0;
  if (step === "name") {
    ui.innerHTML = `<h2>${newborn ? "¡Hola! Acabo de nacer." : "¡Hola! Soy tu mascota."}</h2>
      <p>¿Cómo me quieres llamar?</p>
      <input type="text" id="petBirthName" maxlength="20" autocomplete="off" placeholder="Brainy" aria-label="Nombre de tu mascota" value="${esc(b.name || "")}">
      ${b.msg ? `<p class="warnbox">${esc(b.msg)}</p>` : ""}
      <button type="button" class="primary" data-pet="birth-name"${b.busy ? " disabled" : ""}>${b.busy ? "Guardando…" : "Ponerle ese nombre"}</button>
      <button type="button" class="linkish" data-pet="birth-later">Luego</button>`;
    const inp = $("petBirthName"); inp.focus(); inp.onkeydown = e => { if (e.key === "Enter") petBirthName(false); };
  } else if (step === "color") {
    ui.innerHTML = `<h2>${b.name ? `¡Me llamo ${esc(b.name)}!` : "¡Hola! Soy Brainy."}</h2>
      <p>¿De qué color quieres que sea?</p>${petSwatches(b.color, "birth-color")}
      <p>Tengo hambre de palabras. ¿Me enseñas la primera?</p>
      <button type="button" class="primary" data-pet="birth-end">Empezar</button>`;
  }
}
async function petBirthName(later) {
  const b = pet.birth; if (!b || b.busy) return;
  const name = later ? null : ($("petBirthName").value || "").replace(/\s+/g, " ").trim();
  if (!later && name.length < 2) { b.msg = "Escribe un nombre de al menos 2 letras."; return petBirthStep("name"); }
  b.busy = true; b.msg = ""; petBirthStep("name");
  try { const j = await api("/pet/name", { method: "PUT", body: { name } }); if (j && j.stage) pet.data = j; b.name = later ? null : pet.data.name; b.busy = false; petBirthStep("color"); }
  catch (e) { b.busy = false; b.msg = e.message; petBirthStep("name"); }
}
function petBirthEnd() {
  const b = pet.birth; if (!b) return;
  try { b.ctl && b.ctl.destroy(); } catch (e) {}
  b.box.remove(); document.body.style.overflow = ""; pet.birth = null;
  try { sessionStorage.setItem("wtw_pet_birth_seen", "1"); } catch (e) {}
  petRerender();
}

// ---------- color ----------
function petColorList() {
  if (window.W2WPetDraw && W2WPetDraw.colors) return W2WPetDraw.colors.map(c => ({ key: c.key || null, hex: c.hex }));
  return [null, "blue", "purple", "pink", "coral", "orange", "green", "teal"].map(k => ({ key: k, hex: "" }));
}
function petSwatches(current, kind) {
  return `<div class="pet-swatches" role="radiogroup" aria-label="Color de tu mascota">${petColorList().map(c =>
    `<button type="button" class="pet-sw${(c.key || null) === (current || null) ? " on" : ""}" role="radio" aria-checked="${(c.key || null) === (current || null)}" data-pet="${kind}" data-color="${c.key || ""}" title="${esc(PET_COLOR_NAMES[c.key] || c.key)}" aria-label="${esc(PET_COLOR_NAMES[c.key] || c.key)}" style="${c.hex ? `background:${c.hex}` : ""}"></button>`).join("")}</div>`;
}
async function petSetColor(key, where) {
  const old = pet.data.color || null; if ((key || null) === old) return;
  pet.data.color = key; petRefreshFigs();   // se ve al momento
  if (pet.birth && pet.birth.ctl && pet.birth.ctl.setColor) try { pet.birth.ctl.setColor(key); } catch (e) {}
  if (where === "birth-color") { pet.birth.color = key; petBirthStep("color"); } else petSettingsRender();
  try { const j = await api("/pet/color", { method: "PUT", body: { color: key } }); if (j && j.stage) pet.data = j; }
  catch (e) { pet.data.color = old; petRefreshFigs(); pet.msg = e.message; petSettingsRender(); }
}

// ---------- Ajustes → Brainy ----------
async function petSettingsRender() {
  const box = $("petSettings"); if (!box) return;
  if (!pet.loaded) await petLoad();
  const p = pet.data;
  box.hidden = !p; if (!p) return;
  box.innerHTML = `<h3 class="acct-h">Brainy</h3>
    <label class="inl" for="petModeOn">Modo Brainy <input type="checkbox" id="petModeOn"${petModeOn() ? " checked" : ""}></label>
    <p class="note">Hoy muestra a tu mascota: cuidarla es estudiar. La sesión de siempre sigue a un toque.</p>
    ${petModeOn() ? `<label class="inl" for="petAlertsOn">Avisos de Brainy <input type="checkbox" id="petAlertsOn"${p.web_alerts ? " checked" : ""}></label>
      <p class="note">Te avisa cuando tenga hambre o quiera jugar. Como mucho 2 al día y nunca de noche.</p>` : ""}
    ${pet.naming ? `<label class="inl" for="petNameIn">Nombre de tu mascota <input type="text" id="petNameIn" maxlength="20" value="${esc(p.name)}" autocomplete="off"></label>
      <div class="row"><button type="button" class="primary" data-pet="name-save">Guardar</button><button type="button" data-pet="name-cancel">Cancelar</button></div>`
    : `<div class="row"><button type="button" data-pet="name-edit">Nombre de tu mascota: <b>${esc(p.name)}</b></button></div>`}
    <span>Color de tu mascota</span>${petSwatches(p.color, "set-color")}
    ${petMemoryHTML(p)}
    ${pet.msg ? `<p class="note" aria-live="polite">${esc(pet.msg)}</p>` : ""}`;
  $("petModeOn").onchange = async e => {
    petSetMode(e.target.checked); td.classic = false;
    // Sin Modo Brainy no hay avisos (como en la app).
    if (!e.target.checked && pet.data.web_alerts) await petSetAlerts(false);
    petSettingsRender();
  };
  if ($("petAlertsOn")) $("petAlertsOn").onchange = e => petSetAlerts(e.target.checked);
}
/** Lo que Brainy recuerda de ti (charla y palabras que le enseñaste) y «Olvidar todo». Sin recuerdos, no sale. */
function petMemoryHTML(p) {
  const m = p.memory; if (!m || (!(m.facts || []).length && !(m.taught || []).length)) return "";
  return `<div class="pet-panel"><b>Lo que Brainy recuerda de ti</b>
    ${(m.facts || []).map(f => `<span lang="en">• ${esc(f)}</span>`).join("")}
    ${(m.taught || []).length ? `<span>Palabras que le enseñaste: <b lang="en">${esc(m.taught.join(", "))}</b></span>` : ""}
    <div class="row"><button type="button" data-pet="forget">Olvidar todo</button></div></div>`;
}
async function petForget() {
  if (!confirm("¿Olvidar todo? Brainy olvidará lo que le contaste y las palabras que le enseñaste. Tu progreso y tus palabras no cambian.")) return;
  try { const j = await api("/pet/memory", { method: "DELETE" }); if (j && j.stage) pet.data = j; pet.msg = "Listo: Brainy lo olvidó todo."; }
  catch (e) { pet.msg = e.message; }
  petSettingsRender();
}
/** Avisos de Brainy en la web: los manda el servidor por notificación (hace falta el permiso del navegador). */
async function petSetAlerts(on) {
  const box = $("petAlertsOn"); if (box) box.disabled = true;
  pet.msg = on ? "Activando…" : "";
  try {
    if (on && typeof subscribePush === "function") await subscribePush();
    const j = await api("/pet/alerts", { method: "PUT", body: { enabled: on } });
    if (j && j.stage) pet.data = j;
    pet.msg = on ? "Listo: Brainy te avisará cuando te necesite." : "";
  } catch (e) { pet.msg = e.message; }
  petSettingsRender();
}
async function petSaveName() {
  const name = ($("petNameIn").value || "").replace(/\s+/g, " ").trim();
  if (name.length < 2) { pet.msg = "Escribe un nombre de al menos 2 letras."; return petSettingsRender(); }
  try { const j = await api("/pet/name", { method: "PUT", body: { name } }); if (j && j.stage) pet.data = j; pet.naming = false; pet.msg = ""; }
  catch (e) { pet.msg = e.message; }
  petSettingsRender();
}

// ---------- clics ----------
document.addEventListener("click", e => {
  const b = e.target.closest("[data-pet]"); if (!b) return;
  const k = b.dataset.pet;
  if (k === "open") showTab("pet");
  else if (k === "back") showTab("today");
  else if (k === "classic") { td.classic = true; tdRender(); }
  else if (k === "session") { unlockAudio(); sessStart(); }   // «Mi sesión de hoy» empieza con un solo toque
  else if (k === "talk") petTalk();
  else if (k === "teach") petTeachStart();
  else if (k === "teach-mic") petTeachMic();
  else if (k === "teach-next") { if (pet.teach && pet.teach.result) petTeachAsk(pet.teach.result.next || null); }
  else if (k === "teach-end") petTeachEnd();
  else if (k === "forget") petForget();
  else if (k === "act") { unlockAudio(); petAct(b.dataset.act); }
  else if (k === "birth-name") petBirthName(false);
  else if (k === "birth-later") petBirthName(true);
  else if (k === "birth-color" || k === "set-color") petSetColor(b.dataset.color || null, k);
  else if (k === "birth-end") petBirthEnd();
  else if (k === "name-edit") { pet.naming = true; pet.msg = ""; petSettingsRender(); }
  else if (k === "name-cancel") { pet.naming = false; pet.msg = ""; petSettingsRender(); }
  else if (k === "name-save") petSaveName();
});
// Tocar la animación del nacimiento la adelanta.
document.addEventListener("click", e => { if (pet.birth && pet.birth.step === "anim" && e.target.closest("#petBirthAnim") && pet.birth.ctl && pet.birth.ctl.skip) pet.birth.ctl.skip(); });
