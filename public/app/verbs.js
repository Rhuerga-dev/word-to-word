/* Irregular verbs by family («Verbos irregulares por familias»), inside Practicar.
   - Learn: one family = table base / past / participle (each form with its audio), the trick and the examples.
   - Game «¿De qué familia es?»: pick the family, then say or type the past. The server checks it:
     right = XP («verbs»); wrong = the verb goes into your reviews.
   Audio: say() → GET /api/tts (stored audio → Azure → local voice; the browser's voice if all fail).
   API: GET /verbs, POST /verbs/answer {verb, family, past | heard | audio}. No inline click handlers in the HTML (CSP): data-vb + one handler. */
"use strict";
const vb = { data: null, game: null, busy: false };

const VB_SPK = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H3v6h3l5 4z" fill="currentColor"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/></svg>';
const vbSay = t => `<button type="button" class="linkish" data-vb="say" data-text="${esc(t)}" aria-label="Escuchar ${esc(t)}">${VB_SPK}</button>`;
const vbBack = to => `<button type="button" data-vb="${to}">← Volver</button>`;
const vbShuffle = a => { const b = a.slice(); for (let i = b.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [b[i], b[j]] = [b[j], b[i]]; } return b; };
const vbFam = id => (vb.data.families || []).find(f => f.id === id);

async function vbOpen() {
  const el = $("practiceBody"); if (!el) return;
  vb.game = null;
  if (!vb.data) {
    el.innerHTML = '<p class="note">Cargando los verbos…</p>';
    try { vb.data = await api("/verbs"); } catch (e) { el.innerHTML = `${vbBack("home")}<p class="warnbox">${esc(e.message)}</p>`; vbBind(el); return; }
  }
  const fams = vb.data.families || [];
  if (!fams.length) { el.innerHTML = `${vbBack("home")}<p class="note">Todavía no hay verbos irregulares para tu curso.</p>`; vbBind(el); return; }
  el.innerHTML = `<div class="row" style="justify-content:space-between">${vbBack("home")}<span class="chip">${vb.data.practice.length} verbos</span></div>
    <div class="kind"><span>Verbos irregulares por familias</span><span>8 familias</span></div>
    <p class="note">Los irregulares no son un caos: casi todos siguen un patrón. Aprende la familia y te sabrás muchos de golpe.</p>
    <button type="button" class="primary" data-vb="play">🎯 Jugar: ¿De qué familia es?</button>
    <div class="pr-tiles">${fams.map(f => `<button type="button" class="pr-tile" data-vb="family" data-id="${f.id}">
      <small>Familia ${f.id}</small><b>${esc(f.name)}</b><small>${esc(f.pattern)}</small></button>`).join("")}</div>`;
  vbBind(el);
}

function vbFamily(id) {
  const el = $("practiceBody"), f = vbFam(id); if (!el || !f) return;
  const rows = f.verbs.map(v => `<tr><td><b>${esc(v.base)}</b> ${vbSay(v.base)}</td><td>${esc(v.past)} ${vbSay(v.past)}</td><td>${esc(v.participle)} ${vbSay(v.participle)}</td><td class="note">${esc(v.es)}</td></tr>`).join("");
  const exs = f.verbs.map(v => `<li><p class="ex">${exHTML(v.example)} ${vbSay(plain(v.example))}</p><p class="ex-es">${esc(v.example_es)}</p>${v.trap ? `<p class="warnbox">${esc(v.trap)}</p>` : ""}</li>`).join("");
  el.innerHTML = `${vbBack("list")}
    <div class="kind"><span>Familia ${f.id} · ${esc(f.name)}</span><span>${esc(f.pattern)}</span></div>
    <p class="banner ok"><span>💡 ${esc(f.trick)}</span></p>
    <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:15px">
      <thead><tr><th align="left">Hoy</th><th align="left">Ayer</th><th align="left">He…</th><th align="left">Significa</th></tr></thead><tbody>${rows}</tbody></table></div>
    <div class="section"><h3>En una conversación</h3><p class="ex">${exHTML(f.dialogue.en)} ${vbSay(plain(f.dialogue.en))}</p><p class="ex-es">${esc(f.dialogue.es)}</p></div>
    <div class="section"><h3>Ejemplos</h3><ul class="tips">${exs}</ul></div>
    <button type="button" class="primary" data-vb="play" data-id="${f.id}">🎯 Practicar con el juego</button>`;
  vbBind(el);
  window.scrollTo({ top: 0 });
}

// ---------- Game ----------
function vbPlay() {
  const pool = vbShuffle(vb.data.practice).slice(0, vb.data.rounds || 10);
  vb.game = { list: pool, i: 0, right: 0, xp: 0, added: 0, stage: "family", picked: 0, result: null, msg: "" };
  vbRound();
}

function vbRound() {
  const el = $("practiceBody"), g = vb.game; if (!el || !g) return;
  if (g.i >= g.list.length) return vbEnd();
  const v = g.list[g.i];
  let html = `<div class="row" style="justify-content:space-between">${vbBack("list")}<span class="chip">${g.i + 1} de ${g.list.length}</span></div>
    <div class="kind"><span>¿De qué familia es?</span><span>${g.right} bien</span></div>
    <p class="word" style="font-size:44px">${esc(v.base)} ${vbSay(v.base)}</p><p class="tr">${esc(v.es)}</p>`;
  if (g.stage === "family") {
    html += `<p class="note">Elige su familia:</p><div class="pr-tiles">${vb.data.families.map(f =>
      `<button type="button" class="pr-tile" style="min-height:0" data-vb="pick" data-id="${f.id}"><b>${esc(f.pattern)}</b><small>${esc(f.name)}</small></button>`).join("")}</div>`;
  } else if (g.stage === "past") {
    const ok = g.picked === v.family, f = vbFam(v.family);
    html += `<p class="${ok ? "okmsg" : "warnbox"}">${ok ? "✓ Familia correcta: " : "Es de la familia " + f.id + ": "}<b>${esc(f.name)}</b> (${esc(f.pattern)})</p>
      <p class="note">Ahora el pasado: ¿cómo dices «${esc(v.base)}» ayer?</p>
      <div class="row"><input type="text" id="vbPast" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="40" placeholder="Escribe el pasado" aria-label="El pasado" style="font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:6px;background:var(--bg);color:var(--ink);flex:1;min-width:140px">
      <button type="button" class="primary" data-vb="check" ${vb.busy ? "disabled" : ""}>Comprobar</button>
      <button type="button" data-vb="speak" ${vb.busy ? "disabled" : ""} aria-label="Decirlo con el micrófono">🎙️ Decirlo</button></div>
      <p class="note" aria-live="polite">${esc(g.msg)}</p>`;
  } else {
    const r = g.result, w = r.verb, f = vbFam(w.family);
    html += `<p class="${r.correct ? "okmsg" : "warnbox"}" style="font-size:17px">${r.correct ? "✓ ¡Bien! +" + r.xp_gained + " XP" : "Casi. Así es:"}${r.score != null ? " · voz " + r.score + "%" : ""}</p>
      <p class="tr">${esc(w.base)} ${vbSay(w.base)} → ${esc(w.past)} ${vbSay(w.past)} → ${esc(w.participle)} ${vbSay(w.participle)}</p>
      <p class="ex">${exHTML(w.example)} ${vbSay(plain(w.example))}</p><p class="ex-es">${esc(w.example_es)}</p>
      ${w.trap ? `<p class="warnbox">${esc(w.trap)}</p>` : ""}
      ${r.correct ? "" : `<p class="note">💡 ${esc(f.trick)}</p>`}
      ${r.review_added ? '<p class="note">Lo añadí a tus repasos: volverá mañana en tus fichas.</p>' : ""}
      <button type="button" class="primary" data-vb="next">Siguiente</button>`;
  }
  el.innerHTML = html;
  vbBind(el);
  const inp = $("vbPast");
  if (inp) { inp.focus(); inp.onkeydown = e => { if (e.key === "Enter") vbAnswer({ past: inp.value }); }; }
}

async function vbAnswer(fields, audio) {
  const g = vb.game; if (!g || vb.busy) return;
  const v = g.list[g.i];
  if (!audio && !fields.heard && !String(fields.past || "").trim()) { g.msg = "Escribe el pasado o dilo con el micrófono."; return vbRound(); }
  vb.busy = true; g.msg = "Comprobando…"; vbRound();
  try {
    let body;
    if (audio) { body = new FormData(); body.append("verb", v.base); body.append("family", g.picked); body.append("audio", audio, "voz.wav"); }
    else body = Object.assign({ verb: v.base, family: g.picked }, fields);
    const r = await api("/verbs/answer", { method: "POST", body });
    g.result = r; g.stage = "done"; g.msg = "";
    if (r.correct) { g.right++; g.xp += r.xp_gained || 0; say(r.verb.past); }
    if (r.review_added) g.added++;
  } catch (e) {
    g.msg = e.status === 503 ? "La evaluación de voz no está disponible ahora. Escríbelo." : e.message;
  }
  vb.busy = false; vbRound();
}

async function vbSpeak() {
  const g = vb.game; if (!g || vb.busy) return;
  unlockAudio();
  try {
    if (vb.data.spoken && cfg.pronunciation) {
      g.msg = "Grabando… di el pasado"; vbRound();
      const wav = await recordWav(3000, null, 0.6);
      if (!wav.heard) { g.msg = "No te oí. Habla un poco más cerca."; return vbRound(); }
      return vbAnswer({}, wav);
    }
    g.msg = "Escuchando… di el pasado"; vbRound();
    const alts = await browserListen();
    return vbAnswer({ heard: alts.join(" ") });
  } catch (e) { g.msg = e.message || "No se pudo usar el micrófono."; vbRound(); }
}

function vbEnd() {
  const el = $("practiceBody"), g = vb.game; if (!el || !g) return;
  el.innerHTML = `<div class="done"><h2>${g.right} de ${g.list.length}</h2>
    <p>${g.right === g.list.length ? "¡Perfecto! Te sabes las familias. 🏆" : g.right >= g.list.length / 2 ? "¡Vas muy bien!" : "Poco a poco: repasa las familias y vuelve a jugar."}</p>
    ${g.xp ? `<p class="okmsg">+${g.xp} XP</p>` : ""}
    ${g.added ? `<p class="note">${g.added === 1 ? "1 verbo irá" : g.added + " verbos irán"} a tus repasos.</p>` : ""}
    <div class="row"><button type="button" class="primary" data-vb="play">Jugar otra vez</button>${vbBack("list")}</div></div>`;
  vb.game = null;
  vbBind(el);
  if (typeof refresh === "function") refresh();
}

function vbBind(el) {
  el.querySelectorAll("[data-vb]").forEach(b => b.onclick = () => {
    const a = b.dataset.vb, id = Number(b.dataset.id || 0);
    if (a === "home") return prOpen();
    if (a === "list") return vbOpen();
    if (a === "family") return vbFamily(id);
    if (a === "say") { unlockAudio(); return say(b.dataset.text); }
    if (a === "play") { unlockAudio(); return vbPlay(); }
    if (a === "pick" && vb.game) { vb.game.picked = id; vb.game.stage = "past"; vb.game.msg = ""; return vbRound(); }
    if (a === "check") return vbAnswer({ past: ($("vbPast") || {}).value || "" });
    if (a === "speak") return vbSpeak();
    if (a === "next" && vb.game) { vb.game.i++; vb.game.stage = "family"; vb.game.result = null; return vbRound(); }
  });
}
