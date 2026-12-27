// ---------- Mobile menu ----------
const menuBtn = document.getElementById("menu-btn");
const mobileMenu = document.getElementById("mobile-menu");
const iconOpen = document.getElementById("icon-open");
const iconClose = document.getElementById("icon-close");

if (menuBtn && mobileMenu) {
  menuBtn.addEventListener("click", () => {
    const isHidden = mobileMenu.classList.contains("hidden");
    mobileMenu.classList.toggle("hidden", !isHidden);
    iconOpen.classList.toggle("hidden", !isHidden);
    iconClose.classList.toggle("hidden", isHidden);
  });

  mobileMenu.querySelectorAll("a").forEach((link) => {
    link.addEventListener("click", () => {
      mobileMenu.classList.add("hidden");
      iconOpen.classList.remove("hidden");
      iconClose.classList.add("hidden");
    });
  });
}

// ---------- Sticky header shadow ----------
const header = document.getElementById("header");
if (header) {
  const updateHeader = () => {
    header.classList.toggle("header-scrolled", window.scrollY > 10);
  };
  window.addEventListener("scroll", updateHeader, { passive: true });
  updateHeader();
}

// ---------- FAQ accordion ----------
document.querySelectorAll(".faq-btn").forEach((btn) => {
  btn.addEventListener("click", () => {
    const answer = btn.nextElementSibling;
    const icon = btn.querySelector(".faq-icon");
    const isOpen = answer && !answer.classList.contains("hidden");

    // close all
    document.querySelectorAll(".faq-answer").forEach((a) => a.classList.add("hidden"));
    document.querySelectorAll(".faq-icon").forEach((i) => {
      i.classList.remove("rotate-45");
      i.textContent = "+";
    });

    if (!isOpen && answer) {
      answer.classList.remove("hidden");
      if (icon) {
        icon.classList.add("rotate-45");
        icon.textContent = "×";
      }
    }
  });
});

// ---------- Scroll reveal ----------
const revealElements = document.querySelectorAll(".reveal");
if ("IntersectionObserver" in window) {
  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("revealed");
          observer.unobserve(entry.target);
        }
      });
    },
    { threshold: 0.12 }
  );
  revealElements.forEach((el) => observer.observe(el));
} else {
  revealElements.forEach((el) => el.classList.add("revealed"));
}

// ---------- Gallery lightbox ----------
const lightbox = document.getElementById("lightbox");
const lightboxImg = document.getElementById("lightbox-img");
if (lightbox && lightboxImg) {
  const closeLightbox = () => {
    lightbox.classList.add("hidden");
    lightbox.classList.remove("flex");
    lightboxImg.src = "";
  };
  document.querySelectorAll(".gallery-item").forEach((item) => {
    item.addEventListener("click", () => {
      const img = item.querySelector("img");
      lightboxImg.src = item.dataset.full;
      lightboxImg.alt = img ? img.alt : "";
      lightbox.classList.remove("hidden");
      lightbox.classList.add("flex");
    });
  });
  lightbox.addEventListener("click", (e) => {
    if (e.target !== lightboxImg) closeLightbox();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") closeLightbox();
  });
}

// ---------- Back to top ----------
const backToTop = document.getElementById("back-to-top");
if (backToTop) {
  const hiddenClasses = ["opacity-0", "translate-y-4", "pointer-events-none"];
  const updateBackToTop = () => {
    const show = window.scrollY > 400;
    hiddenClasses.forEach((c) => backToTop.classList.toggle(c, !show));
  };
  window.addEventListener("scroll", updateBackToTop, { passive: true });
  updateBackToTop();
  backToTop.addEventListener("click", () => {
    window.scrollTo({ top: 0, behavior: "smooth" });
  });
}

// ---------- Footer year ----------
const yearEl = document.getElementById("year");
if (yearEl) {
  yearEl.textContent = new Date().getFullYear();
}

// ---------- Order form ----------
const orderForm = document.getElementById("order-form");
if (orderForm) {
  const qtyInputs = [...orderForm.querySelectorAll("input[data-price]")];
  const submitBtn = orderForm.querySelector('[type="submit"]');
  const statusBox = document.getElementById("order-status");
  const taka = (n) => "৳ " + Math.round(n).toLocaleString("en-US");

  // Same rules as order.php, which recalculates the real total.
  const sumBy = (key) =>
    qtyInputs.reduce(
      (sum, input) => sum + Math.max(0, Number(input.value) || 0) * Number(input.dataset[key]),
      0
    );
  const updateTotals = () => {
    const regular = Math.round(sumBy("regular"));
    const subtotal = Math.round(sumBy("price"));
    document.getElementById("order-subtotal").textContent = taka(regular);
    document.getElementById("order-discount").textContent = "− " + taka(regular - subtotal);
    document.getElementById("order-total").textContent = taka(subtotal);
    document.getElementById("order-delivery").textContent =
      subtotal >= 3000 ? "ডেলিভারি ফ্রি 🎉" : "ডেলিভারি চার্জ জেলা অনুযায়ী যোগ হবে";
  };

  const showStatus = (message) => {
    statusBox.textContent = message;
    statusBox.className =
      "mt-4 rounded-xl bg-gold-100 p-4 font-semibold text-accent-700";
  };

  orderForm.addEventListener("input", updateTotals);
  updateTotals();

  // "অর্ডার" buttons on product cards add 1 kg of that product.
  document.querySelectorAll("a[data-product]").forEach((link) => {
    link.addEventListener("click", () => {
      const input = orderForm.querySelector(`[name="qty[${link.dataset.product}]"]`);
      if (input && !Number(input.value)) {
        input.value = 1;
        updateTotals();
      }
    });
  });

  orderForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!qtyInputs.some((input) => Number(input.value) > 0)) {
      showStatus("অন্তত একটি পণ্যের পরিমাণ দিন।");
      return;
    }

    const label = submitBtn.textContent;
    submitBtn.disabled = true;
    submitBtn.textContent = "পাঠানো হচ্ছে…";
    try {
      const response = await fetch(orderForm.action, {
        method: "POST",
        body: new FormData(orderForm),
        headers: { Accept: "application/json" },
      });
      const result = await response.json();
      if (result.ok) {
        sessionStorage.setItem("rfm-order", JSON.stringify(result));
        orderForm.reset();
        window.location.assign("thank-you.html");
        return;
      }
      showStatus(result.message);
    } catch (error) {
      showStatus("দুঃখিত, অর্ডারটি পাঠানো যায়নি। অনুগ্রহ করে Messenger-এ মেসেজ করুন।");
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = label;
    }
  });
}
