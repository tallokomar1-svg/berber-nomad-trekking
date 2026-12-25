/* Statistiques Google Analytics 4, chargées uniquement après accord du visiteur.
   Sans identifiant, ce fichier ne fait rien : ni bandeau, ni suivi.
   Aucun nom, message ou date saisi dans le formulaire n'est transmis. */
(function () {
  "use strict";
  var ID = "G-J0F2PL7TX2"; /* identifiant de mesure Google, format G-XXXXXXXXXX */
  if (!/^G-[A-Z0-9]+$/.test(ID)) return;
  var KEY = "bnt-mesure", MOIS6 = 182 * 864e5, charge = false, pret = false, attente = [], refus = false, bandeau, dernier = "";
  var T = {
    fr: ["Pouvons-nous mesurer l'audience du site avec Google Analytics ? Cela dépose des cookies et nous aide à améliorer le site. Vous pouvez changer d'avis à tout moment.", "Accepter", "Refuser", "Gérer les cookies"],
    en: ["May we measure visits with Google Analytics? This sets cookies and helps us improve the site. You can change your mind at any time.", "Accept", "Decline", "Cookie settings"],
    es: ["¿Podemos medir las visitas con Google Analytics? Utiliza cookies y nos ayuda a mejorar el sitio. Puede cambiar de opinión en cualquier momento.", "Aceptar", "Rechazar", "Gestionar cookies"],
    de: ["Dürfen wir die Besuche mit Google Analytics messen? Dabei werden Cookies gesetzt, die uns helfen, die Website zu verbessern. Sie können Ihre Wahl jederzeit ändern.", "Akzeptieren", "Ablehnen", "Cookie-Einstellungen"],
    it: ["Possiamo misurare le visite con Google Analytics? Usa cookie e ci aiuta a migliorare il sito. Può cambiare idea in qualsiasi momento.", "Accetta", "Rifiuta", "Gestisci i cookie"],
    ar: ["هل تسمحون لنا بقياس زيارات الموقع عبر Google Analytics؟ يستخدم ذلك ملفات تعريف الارتباط ويساعدنا على تحسين الموقع. يمكنكم تغيير رأيكم في أي وقت.", "قبول", "رفض", "إعدادات ملفات الارتباط"]
  };
  function langue() { var l = (document.documentElement.lang || "fr").slice(0, 2); return T[l] ? l : "fr"; }
  function lire() {
    try { var v = JSON.parse(localStorage.getItem(KEY)); if (v && Date.now() - v.t < MOIS6) return v.c; } catch (e) {}
    return null;
  }
  function ecrire(c) { try { localStorage.setItem(KEY, JSON.stringify({ c: c, t: Date.now() })); } catch (e) {} }
  function page() {
    var h = location.hash.replace(/^#/, "");
    return location.pathname.replace(/index\.html$/, "") .replace(/\/$/, "") + (h.charAt(0) === "/" && h !== "/accueil" ? h : "") || "/";
  }
  function gtag() { window.dataLayer.push(arguments); }
  function actif() { return charge && !refus; }
  function envoyer(nom, p) {
    if (!actif()) return;
    p = p || {}; p.page_location = location.origin + page(); p.langue_site = langue();
    if (pret) gtag("event", nom, p); else attente.push([nom, p]);
  }
  function vue() {
    var p = page(); if (!actif() || p === dernier) return;
    dernier = p; envoyer("page_view", { page_title: document.title });
  }
  function demarrer() {
    refus = false; window["ga-disable-" + ID] = !pret;
    if (!charge) {
      /* La balise Google envoie d'elle-même une page vue sans la rubrique (#/treks…) :
         elle reste coupée pendant son chargement, puis seules nos mesures partent. */
      charge = true; window.dataLayer = window.dataLayer || [];
      gtag("js", new Date());
      gtag("config", ID, { send_page_view: false, allow_google_signals: false, allow_ad_personalization_signals: false, page_location: location.origin + page() });
      var s = document.createElement("script"); s.async = true;
      s.onload = function () {
        setTimeout(function () {
          pret = true; if (refus) return;
          window["ga-disable-" + ID] = false;
          attente.splice(0).forEach(function (e) { gtag("event", e[0], e[1]); });
        }, 600);
      };
      s.src = "https://www.googletagmanager.com/gtag/js?id=" + ID; document.head.appendChild(s);
    }
    dernier = ""; vue();
  }
  function arreter() {
    refus = true; attente = []; window["ga-disable-" + ID] = true;
    document.cookie.split(";").forEach(function (c) {
      var n = c.split("=")[0].trim(); if (!/^_ga/.test(n)) return;
      ["", ";domain=" + location.hostname, ";domain=." + location.hostname].forEach(function (d) {
        document.cookie = n + "=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/" + d;
      });
    });
  }
  function choisir(c) { ecrire(c); bandeau.hidden = true; if (c === "oui") demarrer(); else arreter(); }
  function textes() {
    var t = T[langue()];
    bandeau.dir = langue() === "ar" ? "rtl" : "ltr";
    bandeau.querySelector("p").textContent = t[0];
    bandeau.querySelector("[data-c=oui]").textContent = t[1];
    bandeau.querySelector("[data-c=non]").textContent = t[2];
    bandeau.setAttribute("aria-label", t[3]); lien.textContent = t[3];
  }
  var css = document.createElement("style");
  css.textContent = "#bnt-cookies{position:fixed;left:16px;right:16px;bottom:16px;max-width:560px;margin:auto;z-index:120;background:#fffaf0;color:#3a2110;border:1px solid #d9bd8f;border-radius:16px;box-shadow:0 14px 40px rgba(40,20,5,.3);padding:18px 20px;font:400 .98rem/1.5 Archivo,system-ui,sans-serif}#bnt-cookies[hidden]{display:none}#bnt-cookies p{margin:0 0 14px;color:#3a2110;font-size:.98rem}#bnt-cookies div{display:flex;gap:10px}#bnt-cookies button{flex:1;min-height:46px;border-radius:12px;border:1px solid #a63d1c;background:#a63d1c;color:#fff;font:600 .95rem Archivo,system-ui,sans-serif;cursor:pointer}#bnt-cookies button:focus-visible{outline:3px solid #2e4a3f;outline-offset:2px}#bnt-gerer{background:none;border:0;padding:8px 0;font:inherit;color:inherit;text-decoration:underline;cursor:pointer}";
  document.head.appendChild(css);
  bandeau = document.createElement("section"); bandeau.id = "bnt-cookies"; bandeau.hidden = true;
  bandeau.innerHTML = '<p></p><div><button type="button" data-c="non"></button><button type="button" data-c="oui"></button></div>';
  bandeau.addEventListener("click", function (e) { var c = e.target.getAttribute("data-c"); if (c) choisir(c); });
  document.body.appendChild(bandeau);
  var lien = document.createElement("button"); lien.type = "button"; lien.id = "bnt-gerer";
  lien.addEventListener("click", function () { bandeau.hidden = false; bandeau.querySelector("button").focus(); });
  var pied = document.querySelector("footer .foot-bottom") || document.querySelector("footer .wrap") || document.body;
  pied.appendChild(lien);
  textes();
  new MutationObserver(textes).observe(document.documentElement, { attributes: true, attributeFilter: ["lang"] });

  window.addEventListener("hashchange", function () { setTimeout(vue, 150); });
  document.addEventListener("click", function (e) {
    var a = e.target.closest && e.target.closest("a[href]"); if (!a) return;
    var h = a.href;
    if (/^https:\/\/(wa\.me|api\.whatsapp\.com)\//.test(h)) envoyer("clic_whatsapp", { emplacement: a.classList.contains("wa-float") ? "bouton flottant" : a.closest("footer") ? "pied de page" : "page" });
    else if (/^tel:/.test(h)) envoyer("clic_telephone");
    else if (/^mailto:/.test(h)) envoyer("clic_email");
    else if (/booking\.com/.test(h)) envoyer("clic_booking");
  }, true);
  var f = document.getElementById("demande");
  if (f) {
    var demande = function (canal) { return function () { if (f.checkValidity()) envoyer("generate_lead", { canal: canal, offre: f.elements.trek ? f.elements.trek.value : "" }); }; };
    f.addEventListener("submit", demande("whatsapp"), true);
    var b = document.getElementById("emailBtn"); if (b) b.addEventListener("click", demande("email"), true);
  }
  var c = lire();
  if (c === "oui") demarrer(); else if (c !== "non") bandeau.hidden = false;
})();
