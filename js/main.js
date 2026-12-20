/**
 * Shiv Shakti Engineering Works — Multi-Page Vanilla JavaScript
 */

(function () {
  "use strict";

  // =========================================================================
  // Static HTML Form & API Integration Configuration
  // Leave ENQUIRY_API_ENDPOINT empty ("") for pure HTML/JS dispatch via
  // WhatsApp / Email app, or set a JSON endpoint URL (e.g. Formspree/API).
  // =========================================================================
  var ENQUIRY_API_ENDPOINT = "";
  var WHATSAPP_NUMBER = "919887410615";
  var CONTACT_EMAIL = "info@shivshaktiengineeringwork.in";

  function buildWhatsAppUrl(productName, customMessage) {
    var text =
      customMessage ||
      (productName
        ? "Hello Shiv Shakti Engineering Works, I would like to enquire about " +
          productName +
          "."
        : "Hello Shiv Shakti Engineering Works, I would like to enquire about your industrial machinery.");
    return "https://wa.me/" + WHATSAPP_NUMBER + "?text=" + encodeURIComponent(text);
  }

  function buildMailtoUrl(data) {
    var subject = "New Machinery Enquiry: " + data.product + " — " + data.fullName;
    var lines = [
      "Hello Shiv Shakti Engineering Works,",
      "",
      "Product of Interest: " + data.product,
      "Full Name: " + data.fullName,
      "Mobile Number: " + data.mobile,
      data.email ? "Email Address: " + data.email : null,
      "",
      "Message:",
      data.message
    ].filter(function (line) {
      return line !== null;
    });
    return (
      "mailto:" +
      CONTACT_EMAIL +
      "?subject=" +
      encodeURIComponent(subject) +
      "&body=" +
      encodeURIComponent(lines.join("\n"))
    );
  }

  // -------------------------------------------------------------------------
  // 1. Sticky Header Scroll Shadow
  // -------------------------------------------------------------------------
  var siteHeader = document.getElementById("site-header");
  if (siteHeader) {
    window.addEventListener(
      "scroll",
      function () {
        siteHeader.classList.toggle("scrolled", window.scrollY > 12);
      },
      { passive: true }
    );
  }

  // -------------------------------------------------------------------------
  // 2. Mobile Hamburger Menu
  // -------------------------------------------------------------------------
  var menuToggle = document.getElementById("mobile-menu-toggle");
  var mobileNav = document.getElementById("mobile-nav");
  var iconOpen = document.getElementById("menu-icon-open");
  var iconClose = document.getElementById("menu-icon-close");

  function setMobileMenu(open) {
    if (!menuToggle || !mobileNav || !iconOpen || !iconClose) return;
    menuToggle.setAttribute("aria-expanded", String(open));
    menuToggle.setAttribute("aria-label", open ? "Close menu" : "Open menu");
    mobileNav.hidden = !open;
    iconOpen.classList.toggle("hidden", open);
    iconClose.classList.toggle("hidden", !open);
  }

  if (menuToggle && mobileNav) {
    menuToggle.addEventListener("click", function () {
      var isOpen = menuToggle.getAttribute("aria-expanded") === "true";
      setMobileMenu(!isOpen);
    });

    mobileNav.querySelectorAll("a").forEach(function (link) {
      link.addEventListener("click", function () {
        setMobileMenu(false);
      });
    });
  }

  // -------------------------------------------------------------------------
  // 3. Product Preselection (Same-page #contact OR ?product= across pages)
  // -------------------------------------------------------------------------
  var productSelect = document.getElementById("enquiry-product");
  var messageInput = document.getElementById("enquiry-message");
  var contactWhatsAppBtn = document.getElementById("contact-whatsapp-btn");
  var contactWhatsAppLabel = document.getElementById("contact-whatsapp-label");
  var floatingWhatsApp = document.getElementById("floating-whatsapp");
  var floatingWhatsAppLabel = document.getElementById("floating-whatsapp-label");

  function updateProductSelection(productName, updateFloatingLabel) {
    if (productSelect && productName) {
      var hasOption = Array.prototype.some.call(
        productSelect.options,
        function (opt) {
          return opt.value === productName;
        }
      );
      if (!hasOption) {
        var customOpt = document.createElement("option");
        customOpt.value = productName;
        customOpt.textContent = productName;
        productSelect.appendChild(customOpt);
      }
      productSelect.value = productName;
    }

    if (messageInput && productName) {
      messageInput.placeholder =
        "Enquiring about " +
        productName +
        " — describe your operational requirements...";
    }

    if (contactWhatsAppBtn && contactWhatsAppLabel && productName) {
      contactWhatsAppBtn.href = buildWhatsAppUrl(productName);
      contactWhatsAppLabel.textContent =
        "Enquire on WhatsApp (" + productName + ")";
    }

    if (updateFloatingLabel && floatingWhatsApp && floatingWhatsAppLabel && productName) {
      floatingWhatsApp.href = buildWhatsAppUrl(productName);
      floatingWhatsApp.setAttribute(
        "aria-label",
        "Chat on WhatsApp about " + productName
      );
      floatingWhatsAppLabel.textContent = "WhatsApp: " + productName;
    }
  }

  var urlParams = new URLSearchParams(window.location.search);
  var queryProduct = urlParams.get("product");
  if (queryProduct) {
    updateProductSelection(queryProduct, true);
  }

  document.querySelectorAll(".enquire-btn").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var productName = btn.getAttribute("data-product");
      if (!productName) return;

      var localContact = document.getElementById("contact");
      if (localContact && productSelect) {
        updateProductSelection(productName, true);
        localContact.scrollIntoView({ behavior: "smooth" });
      } else {
        window.location.href =
          "contact.html?product=" + encodeURIComponent(productName);
      }
    });
  });

  if (productSelect) {
    productSelect.addEventListener("change", function () {
      updateProductSelection(productSelect.value, true);
      clearFieldError("error-product", productSelect);
    });
  }

  // -------------------------------------------------------------------------
  // 4. Gallery Category Filter & Dynamic Lightbox
  // -------------------------------------------------------------------------
  var galleryCards = Array.prototype.slice.call(
    document.querySelectorAll(".gallery-card")
  );
  var filterButtons = document.querySelectorAll(".filter-btn");

  if (filterButtons.length > 0 && galleryCards.length > 0) {
    filterButtons.forEach(function (btn) {
      btn.addEventListener("click", function () {
        var filter = btn.getAttribute("data-filter") || "all";

        filterButtons.forEach(function (other) {
          other.classList.toggle("active", other === btn);
        });

        galleryCards.forEach(function (card) {
          var category = card.getAttribute("data-filter-group") || "";
          var match = filter === "all" || category === filter;
          card.classList.toggle("hidden", !match);
        });
      });
    });
  }

  var lightbox = document.getElementById("lightbox");
  var lightboxImg = document.getElementById("lightbox-img");
  var lightboxTitle = document.getElementById("lightbox-title");
  var lightboxCategory = document.getElementById("lightbox-category");
  var lightboxAlt = document.getElementById("lightbox-alt");
  var lightboxCounter = document.getElementById("lightbox-counter");
  var lightboxClose = document.getElementById("lightbox-close");
  var lightboxPrev = document.getElementById("lightbox-prev");
  var lightboxNext = document.getElementById("lightbox-next");
  var visibleCards = [];
  var activeVisibleIndex = null;

  function getVisibleGalleryCards() {
    return galleryCards.filter(function (card) {
      return !card.classList.contains("hidden");
    });
  }

  function renderLightbox(index) {
    var card = visibleCards[index];
    if (!card || !lightboxImg) return;
    var img = card.querySelector("img");
    var titleEl = card.querySelector(".gallery-caption h3");
    var catEl = card.querySelector(".gallery-cat");

    activeVisibleIndex = index;
    lightboxImg.src = img ? img.getAttribute("src") || "" : "";
    lightboxImg.alt = img ? img.getAttribute("alt") || "" : "";
    if (lightboxTitle) {
      lightboxTitle.textContent = titleEl ? titleEl.textContent : "";
    }
    if (lightboxCategory) {
      lightboxCategory.textContent = catEl ? catEl.textContent : "";
    }
    if (lightboxAlt) {
      lightboxAlt.textContent = img ? img.getAttribute("alt") || "" : "";
    }
    if (lightboxCounter) {
      lightboxCounter.textContent = index + 1 + " / " + visibleCards.length;
    }
  }

  function openLightbox(clickedCard) {
    if (!lightbox) return;
    visibleCards = getVisibleGalleryCards();
    var idx = visibleCards.indexOf(clickedCard);
    if (idx === -1) return;
    renderLightbox(idx);
    lightbox.classList.remove("hidden");
  }

  function closeLightbox() {
    if (!lightbox) return;
    lightbox.classList.add("hidden");
    activeVisibleIndex = null;
  }

  galleryCards.forEach(function (card) {
    card.addEventListener("click", function () {
      openLightbox(card);
    });
  });

  if (lightboxClose) {
    lightboxClose.addEventListener("click", closeLightbox);
  }

  if (lightboxPrev) {
    lightboxPrev.addEventListener("click", function () {
      if (activeVisibleIndex === null || visibleCards.length === 0) return;
      var prev =
        (activeVisibleIndex - 1 + visibleCards.length) % visibleCards.length;
      renderLightbox(prev);
    });
  }

  if (lightboxNext) {
    lightboxNext.addEventListener("click", function () {
      if (activeVisibleIndex === null || visibleCards.length === 0) return;
      var next = (activeVisibleIndex + 1) % visibleCards.length;
      renderLightbox(next);
    });
  }

  if (lightbox) {
    lightbox.addEventListener("click", function (e) {
      if (e.target === lightbox) {
        closeLightbox();
      }
    });
  }

  document.addEventListener("keydown", function (e) {
    if (activeVisibleIndex !== null) {
      if (e.key === "Escape") closeLightbox();
      if (e.key === "ArrowLeft" && lightboxPrev) lightboxPrev.click();
      if (e.key === "ArrowRight" && lightboxNext) lightboxNext.click();
    } else if (e.key === "Escape") {
      setMobileMenu(false);
    }
  });

  // -------------------------------------------------------------------------
  // 5. Contact Form Validation & Configurable Submission
  // -------------------------------------------------------------------------
  var enquiryForm = document.getElementById("enquiry-form");
  var fullNameInput = document.getElementById("enquiry-full-name");
  var mobileInput = document.getElementById("enquiry-mobile");
  var emailInput = document.getElementById("enquiry-email");
  var formStatus = document.getElementById("form-status");
  var submitBtn = document.getElementById("submit-enquiry-btn");

  function setFieldError(errorId, inputEl, message) {
    var errEl = document.getElementById(errorId);
    if (errEl) errEl.textContent = message;
    if (inputEl) inputEl.classList.add("input-error");
  }

  function clearFieldError(errorId, inputEl) {
    var errEl = document.getElementById(errorId);
    if (errEl) errEl.textContent = "";
    if (inputEl) inputEl.classList.remove("input-error");
  }

  function clearAllErrors() {
    clearFieldError("error-full-name", fullNameInput);
    clearFieldError("error-mobile", mobileInput);
    clearFieldError("error-email", emailInput);
    clearFieldError("error-product", productSelect);
    clearFieldError("error-message", messageInput);
  }

  if (fullNameInput) {
    fullNameInput.addEventListener("input", function () {
      clearFieldError("error-full-name", fullNameInput);
    });
  }
  if (mobileInput) {
    mobileInput.addEventListener("input", function () {
      clearFieldError("error-mobile", mobileInput);
    });
  }
  if (emailInput) {
    emailInput.addEventListener("input", function () {
      clearFieldError("error-email", emailInput);
    });
  }
  if (messageInput) {
    messageInput.addEventListener("input", function () {
      clearFieldError("error-message", messageInput);
    });
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function showStatus(type, htmlContent) {
    if (!formStatus) return;
    formStatus.className = "form-status form-status-" + type;
    formStatus.innerHTML = htmlContent;
    formStatus.classList.remove("hidden");
  }

  function buildWhatsAppFallbackFromForm(data) {
    var lines = [
      "Hello Shiv Shakti Engineering Works,",
      "Product of Interest: " + data.product,
      "Name: " + data.fullName,
      "Mobile: " + data.mobile,
      data.email ? "Email: " + data.email : null,
      "Message: " + data.message
    ].filter(Boolean);
    return buildWhatsAppUrl(data.product, lines.join("\n"));
  }

  if (enquiryForm) {
    enquiryForm.addEventListener("submit", async function (e) {
      e.preventDefault();
      clearAllErrors();
      if (formStatus) formStatus.classList.add("hidden");

      var fullName = fullNameInput ? fullNameInput.value.trim() : "";
      var mobile = mobileInput ? mobileInput.value.trim() : "";
      var email = emailInput ? emailInput.value.trim() : "";
      var product = productSelect ? productSelect.value.trim() : "";
      var message = messageInput ? messageInput.value.trim() : "";

      var hasError = false;

      if (fullName.length < 2) {
        setFieldError(
          "error-full-name",
          fullNameInput,
          "Please enter your full name (at least 2 characters)."
        );
        hasError = true;
      }

      var digits = mobile.replace(/\D/g, "");
      if (digits.length < 10 || digits.length > 13) {
        setFieldError(
          "error-mobile",
          mobileInput,
          "Please enter a valid 10-digit mobile number."
        );
        hasError = true;
      }

      if (email !== "" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        setFieldError(
          "error-email",
          emailInput,
          "Please enter a valid email address or leave it empty."
        );
        hasError = true;
      }

      if (!product) {
        setFieldError(
          "error-product",
          productSelect,
          "Please select a product of interest."
        );
        hasError = true;
      }

      if (message.length < 10) {
        setFieldError(
          "error-message",
          messageInput,
          "Please enter your enquiry message (at least 10 characters)."
        );
        hasError = true;
      }

      if (hasError) return;

      var payload = {
        fullName: fullName,
        mobile: digits,
        email: email,
        product: product,
        message: message
      };

      var whatsappUrl = buildWhatsAppFallbackFromForm(payload);
      var mailtoUrl = buildMailtoUrl(payload);

      if (!ENQUIRY_API_ENDPOINT) {
        showStatus(
          "warning",
          "<p><strong>No automatic mail server connected on static HTML:</strong> Your enquiry has not been submitted automatically — click below to send these details directly via WhatsApp, your email app, or call us now.</p>" +
            '<div class="status-actions">' +
            '<a class="status-btn status-btn-navy" href="' +
            whatsappUrl +
            '" target="_blank" rel="noopener noreferrer">Send These Details via WhatsApp</a>' +
            '<a class="status-btn status-btn-white" href="' +
            mailtoUrl +
            '">Send via Email App</a>' +
            '<a class="status-btn status-btn-white" href="tel:+919887410615">Call 9887410615</a>' +
            "</div>"
        );
        return;
      }

      var submitLabel = submitBtn ? submitBtn.querySelector("span") : null;
      var originalBtnText = submitLabel ? submitLabel.textContent : "";

      if (submitBtn) submitBtn.disabled = true;
      if (submitLabel) submitLabel.textContent = "Sending Enquiry...";

      try {
        var response = await fetch(ENQUIRY_API_ENDPOINT, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify(payload)
        });

        var result = null;
        try {
          result = await response.json();
        } catch (parseErr) {
          result = null;
        }

        if (!response.ok || (result && result.ok === false)) {
          var detailText =
            result && result.message
              ? escapeHtml(result.message)
              : "Server returned HTTP " + response.status + ".";

          showStatus(
            "error",
            "<p>" +
              detailText +
              " Please send your details directly via WhatsApp, email app, or call us now.</p>" +
              '<div class="status-actions">' +
              '<a class="status-btn status-btn-navy" href="' +
              whatsappUrl +
              '" target="_blank" rel="noopener noreferrer">Send These Details via WhatsApp</a>' +
              '<a class="status-btn status-btn-white" href="' +
              mailtoUrl +
              '">Send via Email App</a>' +
              '<a class="status-btn status-btn-white" href="tel:+919887410615">Call 9887410615</a>' +
              "</div>"
          );
          return;
        }

        showStatus(
          "success",
          "<p>" +
            escapeHtml(
              (result && result.message) ||
                "Thank you. Your enquiry has been submitted and our team will get back to you shortly."
            ) +
            "</p>"
        );
        enquiryForm.reset();
        updateProductSelection("Raymond Mill 4 Roller Mill", false);
      } catch (err) {
        showStatus(
          "error",
          "<p>Unable to submit enquiry right now. Please send your details directly via WhatsApp, email app, or call us.</p>" +
            '<div class="status-actions">' +
            '<a class="status-btn status-btn-navy" href="' +
            whatsappUrl +
            '" target="_blank" rel="noopener noreferrer">Send These Details via WhatsApp</a>' +
            '<a class="status-btn status-btn-white" href="' +
            mailtoUrl +
            '">Send via Email App</a>' +
            '<a class="status-btn status-btn-white" href="tel:+919887410615">Call 9887410615</a>' +
            "</div>"
        );
      } finally {
        if (submitBtn) submitBtn.disabled = false;
        if (submitLabel) submitLabel.textContent = originalBtnText;
      }
    });
  }
})();
