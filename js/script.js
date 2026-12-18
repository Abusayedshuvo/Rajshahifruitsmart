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

// ---------- Copy coupon code ----------
const copyBtn = document.getElementById("copy-coupon");
const couponCode = document.getElementById("coupon-code");
if (copyBtn && couponCode) {
  copyBtn.addEventListener("click", () => {
    const code = couponCode.textContent.trim();
    const done = () => {
      copyBtn.textContent = "কপি হয়েছে ✓";
      setTimeout(() => {
        copyBtn.textContent = "কপি করুন";
      }, 2000);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(code).then(done).catch(done);
    } else {
      done();
    }
  });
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
