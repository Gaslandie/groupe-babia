document.documentElement.classList.add("js");

// Le <head> arme un garde-fou qui revele tout le contenu si ce script ne
// demarre pas. Il est desamorce ici, en toute premiere instruction.
window.clearTimeout(window.__babiaReveal);

const CONTACT_EMAIL = document.body?.dataset.contactEmail || "contact@groupebabia.com";
const WHATSAPP_NUMBER = document.body?.dataset.whatsapp || "224620903333";
const SLIDE_DURATION = 5000;
const MEDIA_CAROUSEL_DURATION = 4200;

const reduceMotionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

// Langue de la page : les libelles rendus par le JS (slider, devis, toasts)
// doivent suivre le <html lang> et non rester figes en francais.
const isEnglishPage = document.documentElement.lang?.startsWith("en");

/* ------------------------------------------------------------------ */
/* Utilitaires partages                                                */
/* ------------------------------------------------------------------ */

let toastNode;
let toastTimer;

function showToast(message) {
  if (!toastNode) {
    toastNode = document.createElement("div");
    toastNode.className = "toast";
    toastNode.setAttribute("role", "status");
    toastNode.setAttribute("aria-live", "polite");
    document.body.append(toastNode);
  }

  toastNode.textContent = message;
  toastNode.classList.add("is-visible");
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(() => toastNode.classList.remove("is-visible"), 2600);
}

/* ------------------------------------------------------------------ */
/* En-tete et navigation                                               */
/* ------------------------------------------------------------------ */

const header = document.querySelector(".site-header");
const navToggle = document.querySelector("[data-nav-toggle]");
const nav = document.querySelector("[data-nav]");
const navOpenLabel = isEnglishPage ? "Open menu" : "Ouvrir le menu";
const navCloseLabel = isEnglishPage ? "Close menu" : "Fermer le menu";

function syncHeader() {
  header?.classList.toggle("is-scrolled", window.scrollY > 24);
}

syncHeader();
window.addEventListener("scroll", syncHeader, { passive: true });

if (navToggle && nav) {
  const navItems = Array.from(nav.querySelectorAll("a"));

  function setNavigation(isOpen) {
    nav.classList.toggle("is-open", isOpen);
    navToggle.setAttribute("aria-expanded", String(isOpen));
    navToggle.setAttribute("aria-label", isOpen ? navCloseLabel : navOpenLabel);
    document.body.classList.toggle("nav-open", isOpen);
  }

  function closeNavigation({ restoreFocus = false } = {}) {
    if (!nav.classList.contains("is-open")) {
      return;
    }
    setNavigation(false);
    if (restoreFocus) {
      navToggle.focus({ preventScroll: true });
    }
  }

  setNavigation(false);

  navToggle.addEventListener("click", () => {
    const isOpen = !nav.classList.contains("is-open");
    setNavigation(isOpen);
    if (isOpen) {
      navItems[0]?.focus({ preventScroll: true });
    }
  });

  // Ne pas modifier l'overflow de body : cela déplace son en-tête sticky sur
  // certains navigateurs mobiles. Bloquer seulement les gestes hors du panneau.
  for (const eventName of ["touchmove", "wheel"]) {
    document.addEventListener(eventName, (event) => {
      if (nav.classList.contains("is-open") && !nav.contains(event.target)) {
        event.preventDefault();
      }
    }, { passive: false });
  }

  nav.addEventListener("click", (event) => {
    if (event.target instanceof HTMLAnchorElement) {
      closeNavigation();
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
      closeNavigation({ restoreFocus: true });
      return;
    }

    // Le focus reste dans le menu tant qu'il est ouvert (menu plein ecran mobile).
    if (event.key !== "Tab" || !nav.classList.contains("is-open")) {
      return;
    }

    const focusable = [navToggle, ...navItems];
    const first = focusable[0];
    const last = focusable[focusable.length - 1];

    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  document.addEventListener("click", (event) => {
    if (!nav.contains(event.target) && !navToggle.contains(event.target)) {
      closeNavigation();
    }
  });

  nav.querySelectorAll(".is-active").forEach((link) => {
    link.setAttribute("aria-current", "page");
  });
}

/* ------------------------------------------------------------------ */
/* Hero anime de la page d'accueil                                     */
/* ------------------------------------------------------------------ */

// Le message client reste dans le HTML ; seules les images défilent.
const slideNodes = Array.from(document.querySelectorAll("[data-slide]"));

if (slideNodes.length) {
  const hero = document.querySelector(".hero");
  const hoverQuery = window.matchMedia("(hover: hover)");
  let activeSlide = 0;
  let slideTimer;
  let paused = false;
  let explicitPlay = false;
  const player = document.createElement("button");
  player.type = "button";
  player.className = "hero-playback";
  hero?.prepend(player);

  function updatePlayer() {
    player.hidden = reduceMotionQuery.matches;
    player.textContent = paused
      ? (isEnglishPage ? "Play slides" : "Reprendre le diaporama")
      : (isEnglishPage ? "Pause slides" : "Pause du diaporama");
  }

  player.addEventListener("click", () => {
    paused = !paused;
    explicitPlay = !paused;
    updatePlayer();
    startSlider();
  });
  updatePlayer();

  hero?.style.setProperty("--slide-duration", `${SLIDE_DURATION}ms`);

  /* Les visuels des diapositives 2 a 5 sont retires du balisage et rebranches
     ici : positionnes dans la fenetre mais invisibles, `loading="lazy"` ne les
     differait pas, et ils pesaient sur le premier affichage sans etre vus. */
  function chargerVisuel(slide) {
    const img = slide?.querySelector("img[data-src]");
    if (img) {
      img.src = img.dataset.src;
      delete img.dataset.src;
    }
  }

  // Anticiper une seule image, et uniquement si le diaporama tourne.
  function prepareNextSlide() {
    if (document.readyState === "complete" && hero?.classList.contains("is-playing")) {
      chargerVisuel(slideNodes[(activeSlide + 1) % slideNodes.length]);
    }
  }
  window.addEventListener("load", prepareNextSlide, { once: true });

  function updateSlide(index) {
    activeSlide = (index + slideNodes.length) % slideNodes.length;

    // Charger le visuel avant chaque changement de diapositive.
    chargerVisuel(slideNodes[activeSlide]);

    slideNodes.forEach((slide, slideIndex) => {
      slide.classList.toggle("is-active", slideIndex === activeSlide);
      slide.setAttribute("aria-hidden", String(slideIndex !== activeSlide));
    });

  }

  function canAutoplay() {
    if (paused || reduceMotionQuery.matches || document.hidden) return false;
    return explicitPlay || (
      !(hoverQuery.matches && hero?.matches(":hover")) && !hero?.matches(":focus-within")
    );
  }

  function startSlider() {
    window.clearInterval(slideTimer);
    hero?.classList.remove("is-playing");

    if (!canAutoplay()) {
      return;
    }

    // Relancer le cycle de défilement.
    void hero?.offsetWidth;
    hero?.classList.add("is-playing");
    prepareNextSlide();
    slideTimer = window.setInterval(() => {
      const next = slideNodes[(activeSlide + 1) % slideNodes.length];
      chargerVisuel(next);
      if (next.querySelector("img")?.naturalWidth) {
        updateSlide(activeSlide + 1);
        prepareNextSlide();
      }
    }, SLIDE_DURATION);
  }

  function stopSlider() {
    explicitPlay = false;
    window.clearInterval(slideTimer);
    hero?.classList.remove("is-playing");
  }

  function goTo(index) {
    updateSlide(index);
    startSlider();
  }

  hero?.addEventListener("mouseenter", stopSlider);
  hero?.addEventListener("mouseleave", startSlider);
  hero?.addEventListener("focusin", stopSlider);
  hero?.addEventListener("focusout", (event) => {
    if (!hero.contains(event.relatedTarget)) {
      window.requestAnimationFrame(startSlider);
    }
  });
  hero?.addEventListener("keydown", (event) => {
    if (event.key === "ArrowRight") {
      goTo(activeSlide + 1);
    }
    if (event.key === "ArrowLeft") {
      goTo(activeSlide - 1);
    }
  });

  // Conserver le balayage horizontal sur mobile.
  let touchStartX = null;
  hero?.addEventListener("touchstart", (event) => {
    if (event.target === player) return;
    touchStartX = event.changedTouches[0].clientX;
    stopSlider();
  }, { passive: true });

  hero?.addEventListener("touchend", (event) => {
    if (touchStartX === null) {
      return;
    }
    const delta = event.changedTouches[0].clientX - touchStartX;
    touchStartX = null;
    if (Math.abs(delta) > 45) {
      goTo(activeSlide + (delta < 0 ? 1 : -1));
    } else {
      startSlider();
    }
  }, { passive: true });

  hero?.addEventListener("touchcancel", () => {
    touchStartX = null;
    startSlider();
  });

  document.addEventListener("visibilitychange", () => {
    if (document.hidden) {
      stopSlider();
    } else {
      startSlider();
    }
  });

  reduceMotionQuery.addEventListener?.("change", () => {
    updatePlayer();
    startSlider();
  });

  updateSlide(0);
  startSlider();
}

/* ------------------------------------------------------------------ */
/* Carousels visuels de section                                        */
/* ------------------------------------------------------------------ */

const mediaCarousels = Array.from(document.querySelectorAll("[data-media-carousel]"));

mediaCarousels.forEach((carousel) => {
  const slides = Array.from(carousel.querySelectorAll("[data-media-slide]"));
  const dots = Array.from(carousel.querySelectorAll("[data-media-dot]"));

  if (slides.length < 2) {
    return;
  }

  let activeMedia = 0;
  let mediaTimer;
  let isPaused = false;

  function updateMedia(index) {
    activeMedia = (index + slides.length) % slides.length;

    slides.forEach((slide, slideIndex) => {
      const isActive = slideIndex === activeMedia;
      slide.classList.toggle("is-active", isActive);
      slide.setAttribute("aria-hidden", String(!isActive));
    });

    dots.forEach((dot, dotIndex) => {
      const isActive = dotIndex === activeMedia;
      dot.classList.toggle("is-active", isActive);
      dot.setAttribute("aria-pressed", String(isActive));
    });
  }

  function canPlayMedia() {
    return !isPaused && !reduceMotionQuery.matches && !document.hidden;
  }

  function stopMedia() {
    window.clearInterval(mediaTimer);
  }

  function startMedia() {
    stopMedia();
    if (canPlayMedia()) {
      mediaTimer = window.setInterval(() => updateMedia(activeMedia + 1), MEDIA_CAROUSEL_DURATION);
    }
  }

  function goToMedia(index) {
    updateMedia(index);
    startMedia();
  }

  dots.forEach((dot) => {
    dot.addEventListener("click", () => goToMedia(Number(dot.dataset.mediaDot)));
  });

  carousel.addEventListener("mouseenter", stopMedia);
  carousel.addEventListener("mouseleave", startMedia);
  carousel.addEventListener("focusin", () => {
    isPaused = true;
    stopMedia();
  });
  carousel.addEventListener("focusout", (event) => {
    if (carousel.contains(event.relatedTarget)) {
      return;
    }
    isPaused = false;
    startMedia();
  });

  document.addEventListener("visibilitychange", () => {
    if (document.hidden) {
      stopMedia();
    } else {
      startMedia();
    }
  });

  reduceMotionQuery.addEventListener?.("change", startMedia);

  updateMedia(0);
  startMedia();
});

/* ------------------------------------------------------------------ */
/* Catalogue : contact direct par produit                              */
/* ------------------------------------------------------------------ */

const productWhatsAppLinks = Array.from(document.querySelectorAll("[data-product-whatsapp]"));

productWhatsAppLinks.forEach((link) => {
  const product = link.dataset.productWhatsapp;
  if (!product) {
    return;
  }

  const message = isEnglishPage
    ? `Hello Groupe Babia, I would like information about ${product}. Please contact me.`
    : `Bonjour Groupe Babia, je souhaite avoir des informations sur ${product}. Merci de me recontacter.`;

  link.setAttribute("href", `https://wa.me/${WHATSAPP_NUMBER}?text=${encodeURIComponent(message)}`);
});

/* ------------------------------------------------------------------ */
/* Catalogue : filtres                                                 */
/* ------------------------------------------------------------------ */

const filterButtons = Array.from(document.querySelectorAll("[data-filter]"));
const productCards = Array.from(document.querySelectorAll("[data-category]"));
const filterResult = document.querySelector("[data-filter-result]");
const filterEmpty = document.querySelector("[data-filter-empty]");

if (filterButtons.length && productCards.length) {
  function countFor(filter) {
    return filter === "all"
      ? productCards.length
      : productCards.filter((card) => card.dataset.category === filter).length;
  }

  function applyFilter(filter, { announce = true } = {}) {
    let visible = 0;

    productCards.forEach((card) => {
      const shouldShow = filter === "all" || card.dataset.category === filter;
      card.hidden = !shouldShow;
      if (shouldShow) {
        visible += 1;
      }
    });

    filterButtons.forEach((item) => {
      const isActive = item.dataset.filter === filter;
      item.classList.toggle("is-active", isActive);
      item.setAttribute("aria-pressed", String(isActive));
    });

    if (filterEmpty) {
      filterEmpty.hidden = visible > 0;
    }

    if (filterResult && announce) {
      filterResult.textContent = isEnglishPage
        ? `${visible} product${visible > 1 ? "s" : ""} shown`
        : `${visible} produit${visible > 1 ? "s" : ""} affiché${visible > 1 ? "s" : ""}`;
    }
  }

  // Compteurs affiches sur chaque filtre : l'utilisateur sait ce qu'il va obtenir.
  filterButtons.forEach((button) => {
    const filter = button.dataset.filter;
    const badge = document.createElement("span");
    badge.className = "filter-count";
    badge.textContent = String(countFor(filter));
    badge.setAttribute("aria-hidden", "true");
    button.append(badge);

    button.addEventListener("click", () => applyFilter(filter));
  });

  const initial = filterButtons.find((button) => button.classList.contains("is-active"));
  applyFilter(initial?.dataset.filter ?? "all", { announce: false });
}

/* ------------------------------------------------------------------ */
/* Formulaire de contact                                               */
/* ------------------------------------------------------------------ */

// La carte externe ne se charge qu’à la demande du visiteur.
const loadMap = document.querySelector("[data-load-map]");
const mapFrame = document.querySelector(".map-frame iframe[data-src]");
if (loadMap && mapFrame) {
  loadMap.hidden = false;
  loadMap.addEventListener("click", () => {
    mapFrame.src = mapFrame.dataset.src;
    mapFrame.hidden = false;
    loadMap.hidden = true;
    mapFrame.focus({ preventScroll: true });
  }, { once: true });
}

const contactForm = document.querySelector("[data-contact-form]");

if (contactForm) {
  const contactWhatsApp = document.querySelector("[data-contact-whatsapp]");
  const statusNode = document.querySelector("[data-form-status]");
  const statusTitle = document.querySelector("[data-form-status-title]");
  const statusText = document.querySelector("[data-form-status-text]");
  const copyButton = document.querySelector("[data-copy-message]");
  const submitButton = contactForm.querySelector('button[type="submit"]');
  const submitDefaultText = submitButton?.textContent ?? "";
  const isEnglishContact = document.documentElement.lang.toLowerCase().startsWith("en");
  const needField = contactForm.elements.namedItem("need");
  const messageField = contactForm.elements.namedItem("message");

  const fallbackActions = contactForm.querySelector("[data-fallback-actions]");
  const emailDraft = contactForm.querySelector("[data-email-message]");
  let sending = false;
  let recorded = false;

  const ERROR_MESSAGES = {
    valueMissing: isEnglishContact ? "This field is required to process your request." : "Ce champ est nécessaire pour traiter votre demande.",
    typeMismatch: isEnglishContact ? "The format entered does not look valid." : "Le format saisi ne semble pas valide."
  };

  contactForm.setAttribute("novalidate", "");

  function fieldWrapper(control) {
    return control.closest(".field");
  }

  function clearError(control) {
    const wrapper = fieldWrapper(control);
    wrapper?.classList.remove("is-invalid");
    control.removeAttribute("aria-invalid");
    control.removeAttribute("aria-describedby");
  }

  function showError(control, message) {
    const wrapper = fieldWrapper(control);
    if (!wrapper) {
      return;
    }

    const errorNode = wrapper.querySelector(".field-error");
    if (errorNode) {
      errorNode.textContent = message || (control.validity.valueMissing
        ? ERROR_MESSAGES.valueMissing
        : ERROR_MESSAGES.typeMismatch);
      control.setAttribute("aria-describedby", errorNode.id);
    }

    wrapper.classList.add("is-invalid");
    control.setAttribute("aria-invalid", "true");
  }

  function validate({ focusFirst = false } = {}) {
    const controls = Array.from(contactForm.querySelectorAll("input, select, textarea"));
    let firstInvalid = null;

    controls.forEach((control) => {
      if (control.checkValidity()) {
        clearError(control);
      } else {
        showError(control);
        firstInvalid = firstInvalid ?? control;
      }
    });

    if (firstInvalid && focusFirst) {
      firstInvalid.focus();
      firstInvalid.scrollIntoView({ block: "center", behavior: reduceMotionQuery.matches ? "auto" : "smooth" });
    }

    return !firstInvalid;
  }

  function showServerErrors(errors) {
    if (!errors || typeof errors !== "object") {
      return false;
    }

    let firstInvalid = null;

    Object.entries(errors).forEach(([name, message]) => {
      const control = contactForm.elements.namedItem(name);
      if (!(control instanceof HTMLElement)) {
        return;
      }

      showError(control, String(message));
      firstInvalid = firstInvalid ?? control;
    });

    if (firstInvalid) {
      firstInvalid.focus();
      firstInvalid.scrollIntoView({ block: "center", behavior: reduceMotionQuery.matches ? "auto" : "smooth" });
    }

    return Boolean(firstInvalid);
  }

  function messageBody() {
    const data = new FormData(contactForm);
    const value = (key) => String(data.get(key) ?? "").trim() || "-";

    return [
      isEnglishContact ? "Hello Groupe Babia," : "Bonjour Groupe Babia,",
      "",
      `${isEnglishContact ? "Name" : "Nom"} : ${value("name")}`,
      `${isEnglishContact ? "Company" : "Entreprise"} : ${value("company")}`,
      `${isEnglishContact ? "Email" : "E-mail"} : ${value("email")}`,
      `${isEnglishContact ? "Phone" : "Téléphone"} : ${value("phone")}`,
      `${isEnglishContact ? "Request type" : "Besoin"} : ${value("need")}`,
      `${isEnglishContact ? "Country / destination" : "Pays / destination"} : ${value("destination")}`,
      `${isEnglishContact ? "Expected timing" : "Calendrier souhaité"} : ${value("timeline")}`,
      "",
      `${isEnglishContact ? "Message" : "Message"} :`,
      value("message"),
      "",
      isEnglishContact ? "Please contact me back." : "Merci de me recontacter."
    ].join("\n");
  }

  function mailtoLink() {
    return `mailto:${CONTACT_EMAIL}?subject=${encodeURIComponent("Contact Groupe Babia")}&body=${encodeURIComponent(messageBody())}`;
  }

  function syncWhatsApp() {
    if (!contactWhatsApp) {
      return;
    }
    contactWhatsApp.setAttribute("href", `https://wa.me/${WHATSAPP_NUMBER}?text=${encodeURIComponent(messageBody())}`);
  }

  function setStatus(title, text, variant) {
    if (!statusNode || !statusTitle || !statusText) {
      return;
    }
    statusTitle.textContent = title;
    statusText.textContent = text;
    statusNode.classList.toggle("is-error", variant === "error" || variant === "fallback");
    if (fallbackActions) {
      fallbackActions.hidden = variant !== "fallback";
    }
    statusNode.hidden = false;
    if (!contactForm.querySelector('[aria-invalid="true"]')) {
      statusNode.scrollIntoView({ block: "nearest", behavior: reduceMotionQuery.matches ? "auto" : "smooth" });
    }
  }

  contactForm.addEventListener("input", (event) => {
    recorded = false;
    if (submitButton && !sending) {
      submitButton.disabled = false;
      submitButton.textContent = submitDefaultText;
    }
    syncWhatsApp();
    if (statusNode) {
      statusNode.hidden = true;
    }
    const control = event.target;
    if (control instanceof HTMLElement && fieldWrapper(control)?.classList.contains("is-invalid") && control.checkValidity()) {
      clearError(control);
    }
  });

  contactForm.addEventListener(
    "blur",
    (event) => {
      const control = event.target;
      if (!(control instanceof HTMLElement) || !("checkValidity" in control)) {
        return;
      }
      if (control.value === "" && !control.hasAttribute("required")) {
        return;
      }
      if (control.checkValidity()) {
        clearError(control);
      } else {
        showError(control);
      }
    },
    true
  );

  function offerAlternatives(unsaved) {
    const title = unsaved
      ? (isEnglishContact ? "Request not saved" : "Demande non enregistrée")
      : (isEnglishContact ? "Receipt not confirmed" : "Réception non confirmée");
    setStatus(
      title,
      isEnglishContact
        ? `You can send your message to ${CONTACT_EMAIL} or use WhatsApp. Complete the send in the app you choose.`
        : `Vous pouvez envoyer votre message à ${CONTACT_EMAIL} ou utiliser WhatsApp. Confirmez l’envoi dans l’application choisie.`,
      "fallback"
    );
  }

  emailDraft?.addEventListener("click", () => {
    emailDraft.href = mailtoLink();
  });

  contactForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (sending || recorded) {
      return;
    }

    if (!validate({ focusFirst: true })) {
      setStatus(
        isEnglishContact ? "Some information is missing" : "Quelques informations manquent",
        isEnglishContact ? "Please correct the highlighted fields, then send your request again." : "Corrigez les champs signalés en rouge, puis renvoyez votre demande.",
        "error"
      );
      return;
    }

    sending = true;
    syncWhatsApp();
    if (statusNode) {
      statusNode.hidden = true;
    }
    const submitted = new FormData(contactForm);
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 20000);

    if (submitButton) {
      submitButton.disabled = true;
      submitButton.textContent = submitButton.dataset.loadingText || (isEnglishContact ? "Sending..." : "Envoi en cours...");
    }

    try {
      const response = await fetch(contactForm.action || "contact-submit.php", {
        method: "POST",
        signal: controller.signal,
        body: submitted,
        headers: { Accept: "application/json" }
      });
      const payload = await response.json();

      if (response.ok && payload.ok === true) {
        // En cas de saisie pendant la requête, le nouveau brouillon reste envoyable.
        const current = new FormData(contactForm);
        recorded = Array.from(submitted).every(([key, value]) => current.get(key) === value);
        setStatus(
          payload.title || (isEnglishContact ? "Request received" : "Demande reçue"),
          payload.message || (isEnglishContact ? "Your request has been recorded. Our team will get back to you shortly." : "Votre demande a été enregistrée. Notre équipe vous recontactera rapidement.")
        );
        return;
      }

      if (payload.errors && showServerErrors(payload.errors)) {
        setStatus(
          payload.title || (isEnglishContact ? "Some information is missing" : "Quelques informations manquent"),
          payload.message || (isEnglishContact ? "Please correct the highlighted fields, then send your request again." : "Corrigez les champs signalés, puis renvoyez votre demande."),
          "error"
        );
        return;
      }

      // Une panne réseau ne signifie pas que la base a refusé la demande.
      offerAlternatives(payload.saved === false);
    } catch {
      offerAlternatives(false);
    } finally {
      window.clearTimeout(timeout);
      sending = false;
      if (submitButton) {
        submitButton.disabled = recorded;
        submitButton.textContent = recorded
          ? (isEnglishContact ? "Request saved" : "Demande enregistrée")
          : submitDefaultText;
      }
    }
  });

  copyButton?.addEventListener("click", async () => {
    const text = `${isEnglishContact ? "To" : "À"} : ${CONTACT_EMAIL}\n\n${messageBody()}`;
    try {
      await navigator.clipboard.writeText(text);
      showToast(isEnglishContact ? "Message copied to clipboard" : "Message copié dans le presse-papiers");
    } catch {
      showToast(isEnglishContact ? `Copy failed. Email us at ${CONTACT_EMAIL}` : `Copie impossible. Écrivez-nous à ${CONTACT_EMAIL}`);
    }
  });

  // Les anciennes URL FR et EN restent valides, indépendamment des libellés.
  const params = new URLSearchParams(window.location.search);
  const requestKey = params.get("besoin") ?? params.get("need") ?? "";

  const PRODUCT_REQUESTS = {
    cocoa: isEnglishContact ? "Price request: Cocoa beans\nQuantity:\nPackaging and quality specifications:\nDestination and timing:" : "Demande de prix : Fèves de cacao\nQuantité :\nConditionnement et exigences de qualité :\nDestination et calendrier :",
    coffee: isEnglishContact ? "Price request: Coffee beans\nQuantity:\nPackaging and quality specifications:\nDestination and timing:" : "Demande de prix : Grains de café\nQuantité :\nConditionnement et exigences de qualité :\nDestination et calendrier :",
    cashew: isEnglishContact ? "Price request: Raw cashew nuts in shells\nQuantity:\nPackaging and quality specifications:\nDestination and timing:" : "Demande de prix : Noix de cajou brutes en coque\nQuantité :\nConditionnement et exigences de qualité :\nDestination et calendrier :",
    sesame: isEnglishContact ? "Price request: Sesame seeds\nQuantity:\nPackaging and quality specifications:\nDestination and timing:" : "Demande de prix : Graines de sésame\nQuantité :\nConditionnement et exigences de qualité :\nDestination et calendrier :",
    soybeans: isEnglishContact ? "Price request: Soybeans\nQuantity:\nPackaging and quality specifications:\nDestination and timing:" : "Demande de prix : Graines de soja\nQuantité :\nConditionnement et exigences de qualité :\nDestination et calendrier :",
    honey: isEnglishContact ? "Price request: Honey\nQuantity:\nPackaging and quality specifications:\nDestination and timing:" : "Demande de prix : Miel\nQuantité :\nConditionnement et exigences de qualité :\nDestination et calendrier :",

    hevea: isEnglishContact
      ? "Natural rubber price request (FOB / CFR)\nProduct: Cup Lump Rubber / TSR 10 / TSR 20 / RSS\nQuantity (minimum 1 × 40 ft container):\nDRC (dry rubber content):\nOther specifications:\nDestination and timing:"
      : "Demande de prix caoutchouc naturel (FOB / CFR)\nProduit : Cup Lump Rubber / TSR 10 / TSR 20 / RSS\nQuantité (minimum 1 conteneur de 40 pieds) :\nDRC (teneur en caoutchouc sec) :\nAutres spécifications :\nDestination et calendrier :",
    cotton: isEnglishContact
      ? "Cotton price request (FOB Conakry)\nProduct: Cotton Lint (225 kg bales) / Seed Cotton / Cotton Seeds\nQuantity (minimum 1 × 40 ft container):\nStaple length, micronaire, strength, grade:\nRequired documents:\nDestination and timing:"
      : "Demande de prix coton (FOB Conakry)\nProduit : Coton fibre (balles de 225 kg) / Coton graine / Graines de coton\nQuantité (minimum 1 conteneur de 40 pieds) :\nLongueur de fibre, micronaire, résistance, grade :\nDocuments nécessaires :\nDestination et calendrier :"
  };

  const aliases = {
    peche: "fishing", btp: "construction", mines: "mining",
    "agro-industrie": "agro-industry", agro: "agro-industry",
    agroalimentaire: "agro-industry", "agri-food": "agro-industry"
  };
  const catalog = JSON.parse(contactForm.dataset.productNames || "{}");
  if (Object.hasOwn(catalog, requestKey)) {
    const label = catalog[requestKey];
    PRODUCT_REQUESTS[requestKey] = isEnglishContact
      ? "Price request: " + label + "\nQuantity:\nDestination:"
      : "Demande de prix : " + label + "\nQuantité :\nDestination :";
  }
  const isProduct = Object.hasOwn(PRODUCT_REQUESTS, requestKey);
  const category = isProduct ? "import-export"
    : (Object.hasOwn(aliases, requestKey) ? aliases[requestKey] : requestKey);
  const requestedOption = Array.from(needField.options).find(option => option.dataset.need === category);
  if (requestedOption) {
    requestedOption.selected = true;
  }
  if (isProduct && messageField instanceof HTMLTextAreaElement && !messageField.value) {
    messageField.value = PRODUCT_REQUESTS[requestKey];
  }

  // Seul le code public du produit ou du secteur passe dans le lien de langue.
  const switchLanguage = document.querySelector("a.language-link");
  function syncLanguageLink() {
    if (!switchLanguage) {
      return;
    }
    const selected = needField.selectedOptions[0]?.dataset.need;
    const url = new URL(switchLanguage.href);
    url.search = "";
    url.hash = "";
    if (selected) {
      const product = isProduct && selected === "import-export";
      const frKeys = { fishing: "peche", construction: "btp", mining: "mines", "agro-industry": "agro-industrie" };
      const food = selected === "agro-industry" && ["agroalimentaire", "agri-food"].includes(requestKey);
      const key = food
        ? (isEnglishContact ? "agroalimentaire" : "agri-food")
        : (isEnglishContact ? (frKeys[selected] || selected) : selected);
      url.searchParams.set(isEnglishContact ? "besoin" : "need", product ? requestKey : key);
      url.hash = "formulaire";
    }
    switchLanguage.href = url.href;
  }
  needField.addEventListener("change", syncLanguageLink);
  syncLanguageLink();
  syncWhatsApp();
}

/* ------------------------------------------------------------------ */
/* Retour en haut de page                                              */
/* ------------------------------------------------------------------ */

const toTop = document.createElement("button");
toTop.type = "button";
toTop.className = "to-top";
toTop.setAttribute("aria-label", isEnglishPage ? "Back to top" : "Revenir en haut de la page");
toTop.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m0 0-6 6m6-6 6 6"/></svg>';
document.body.append(toTop);

toTop.addEventListener("click", () => {
  window.scrollTo({ top: 0, behavior: reduceMotionQuery.matches ? "auto" : "smooth" });
  document.querySelector(".skip-link")?.focus();
});

function syncToTop() {
  toTop.classList.toggle("is-visible", window.scrollY > window.innerHeight);
}

syncToTop();
window.addEventListener("scroll", syncToTop, { passive: true });

/* ------------------------------------------------------------------ */
/* Apparitions au defilement                                           */
/* ------------------------------------------------------------------ */

/* L'etat cache vient du CSS. Ce script ne fait que deux choses : calculer le
   decalage de chaque element au sein de son groupe, et poser `is-visible`
   quand le groupe entre dans le champ. */

// Conteneurs dont les enfants apparaissent en cascade.
const REVEAL_GROUPES = [
  ".activity-grid",
  ".service-grid",
  ".metric-grid",
  ".news-grid",
  ".product-grid",
  ".commitment-grid",
  ".trust-strip",
  ".timeline",
  ".contact-list"
].join(", ");

// Elements qui apparaissent seuls.
const REVEAL_SEULS = [
  ".section-heading",
  ".intro-copy",
  ".content-panel",
  ".export-content",
  ".export-media",
  ".media-band > img",
  ".media-band > .media-carousel",
  ".form-card"
].join(", ");

const REVEAL_PAS = 70;
const REVEAL_PAS_MAX = 5;

if (!("IntersectionObserver" in window)) {
  // Navigateur trop ancien : on affiche tout plutot que de risquer du contenu
  // invisible.
  document.documentElement.classList.add("no-reveal");
} else if (!reduceMotionQuery.matches) {
  const reveler = (element) => element.classList.add("is-visible");

  const observateur = new IntersectionObserver(
    (entrees, observer) => {
      entrees.forEach((entree) => {
        if (!entree.isIntersecting) {
          return;
        }

        const cible = entree.target;
        observer.unobserve(cible);

        // Un groupe revele tous ses enfants d'un coup : la cascade se lit comme
        // un seul geste, au lieu de dependre du moment ou chaque carte entre.
        if (cible.dataset.revealGroupe !== undefined) {
          Array.from(cible.children).forEach(reveler);
        } else {
          reveler(cible);
        }
      });
    },
    // Seuil a 0 et marge fixe plutot qu'en pourcentage : le declenchement ne
    // depend plus de la hauteur de l'element. Avec un seuil en pourcentage, une
    // grille tres haute attendait qu'une grande partie soit visible, et un titre
    // arrete dans la bande basse de l'ecran pouvait rester invisible.
    { rootMargin: "0px 0px -64px 0px", threshold: 0 }
  );

  document.querySelectorAll(REVEAL_GROUPES).forEach((groupe) => {
    Array.from(groupe.children).forEach((enfant, index) => {
      // Le decalage est plafonne : au-dela de quelques elements, attendre plus
      // longtemps ne se lit plus comme une cascade mais comme une lenteur.
      const rang = Math.min(index, REVEAL_PAS_MAX);
      enfant.style.setProperty("--rv-delay", `${rang * REVEAL_PAS}ms`);
    });

    groupe.dataset.revealGroupe = "";
    observateur.observe(groupe);
  });

  document.querySelectorAll(REVEAL_SEULS).forEach((element) => {
    observateur.observe(element);
  });
}

/* ------------------------------------------------------------------ */
/* Chargement de page                                                  */
/* ------------------------------------------------------------------ */

/* Le site sert des pages completes : entre le clic et l'arrivee, le navigateur
   laisse l'ancienne page figee. Un seul indicateur, un cercle qui tourne sur un
   fond clair qui masque l'ancienne page, et rien a l'arrivee : la nouvelle page
   s'affiche directement. */

// En-deca de ce delai, la page suivante arrive avant le cercle : l'afficher
// produirait un clignotement plus genant que l'attente qu'il masque.
const ROUTE_LOADER_DELAY = 120;
// Navigation abandonnee par le navigateur (telechargement, protocole inconnu,
// annulation) : sans ce filet, le cercle resterait affiche indefiniment.
const ROUTE_SAFETY_DELAY = 12000;

const routeText = isEnglishPage ? "Loading…" : "Chargement en cours…";

let routeLoaderNode;
let routeShowTimer;
let routeSafetyTimer;
let routeIsRunning = false;

function buildRouteLoader() {
  const loader = document.createElement("div");
  loader.className = "route-loader";
  loader.setAttribute("role", "status");
  loader.setAttribute("aria-live", "polite");

  const spinner = document.createElement("span");
  spinner.className = "route-spinner";
  spinner.setAttribute("aria-hidden", "true");

  // Texte lu par les lecteurs d'ecran seulement : visuellement, le cercle suffit.
  const text = document.createElement("span");
  text.className = "visually-hidden";
  text.textContent = routeText;

  loader.append(spinner, text);
  document.body.append(loader);
  routeLoaderNode = loader;
}

function routeReset() {
  routeIsRunning = false;
  window.clearTimeout(routeShowTimer);
  window.clearTimeout(routeSafetyTimer);
  routeLoaderNode.classList.remove("is-active");
}

function routeStart() {
  if (routeIsRunning) {
    return;
  }

  routeIsRunning = true;
  routeShowTimer = window.setTimeout(() => routeLoaderNode.classList.add("is-active"), ROUTE_LOADER_DELAY);
  routeSafetyTimer = window.setTimeout(routeReset, ROUTE_SAFETY_DELAY);
}

function routeShouldIntercept(event, link) {
  if (event.defaultPrevented || event.button !== 0) {
    return false;
  }

  // Clic modifie : le navigateur ouvre un onglet ou une fenetre, la page
  // courante reste affichee. Aucun cercle a poser.
  if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
    return false;
  }

  if (link.hasAttribute("download") || (link.target && link.target !== "_self")) {
    return false;
  }

  if ((link.getAttribute("href") || "").startsWith("#")) {
    return false;
  }

  let target;

  try {
    target = new URL(link.href, window.location.href);
  } catch {
    return false;
  }

  // mailto:, tel: et les domaines externes ont une origine differente : ils ne
  // remplacent pas la page courante.
  if (target.origin !== window.location.origin) {
    return false;
  }

  // Ancre sur la meme page : defilement, pas navigation.
  return !(
    target.hash &&
    target.pathname === window.location.pathname &&
    target.search === window.location.search
  );
}

buildRouteLoader();

document.addEventListener("click", (event) => {
  const link = event.target instanceof Element ? event.target.closest("a[href]") : null;

  if (link && routeShouldIntercept(event, link)) {
    routeStart();
  }
});

document.addEventListener("keydown", (event) => {
  // Echap annule la navigation cote navigateur : sans ce rappel, le cercle
  // resterait sur une page qui, elle, ne part plus, jusqu'au filet de securite.
  if (event.key === "Escape" && routeIsRunning) {
    routeReset();
  }
});

window.addEventListener("pageshow", (event) => {
  // Retour arriere depuis le cache : la page revient telle qu'elle etait
  // partie, cercle compris. Il faut la rendre a son etat normal.
  if (event.persisted) {
    routeReset();
  }
});
