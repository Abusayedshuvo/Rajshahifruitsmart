// ---------- Google Analytics 4 + Meta Pixel ----------
// Paste your IDs between the quotes. A tracker stays off while its ID is empty.
const GA_MEASUREMENT_ID = "G-6YP07E0XTF"; // looks like "G-XXXXXXXXXX"
const META_PIXEL_ID = "989217907404843"; // a 15-16 digit number

if (GA_MEASUREMENT_ID) {
  const gaScript = document.createElement("script");
  gaScript.async = true;
  gaScript.src = "https://www.googletagmanager.com/gtag/js?id=" + GA_MEASUREMENT_ID;
  document.head.appendChild(gaScript);

  window.dataLayer = window.dataLayer || [];
  window.gtag = function () {
    window.dataLayer.push(arguments);
  };
  gtag("js", new Date());
  gtag("config", GA_MEASUREMENT_ID);
}

if (META_PIXEL_ID) {
  // Standard Meta Pixel loader
  !function (f, b, e, v, n, t, s) {
    if (f.fbq) return;
    n = f.fbq = function () {
      n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments);
    };
    if (!f._fbq) f._fbq = n;
    n.push = n;
    n.loaded = !0;
    n.version = "2.0";
    n.queue = [];
    t = b.createElement(e);
    t.async = !0;
    t.src = v;
    s = b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t, s);
  }(window, document, "script", "https://connect.facebook.net/en_US/fbevents.js");

  fbq("init", META_PIXEL_ID);
  fbq("track", "PageView");
}

// Called after an order is emailed successfully. No customer details are sent.
function trackOrder(order) {
  if (window.gtag) {
    gtag("event", "purchase", {
      transaction_id: order.orderId,
      value: order.total,
      currency: "BDT",
      items: order.items.map((i) => ({
        item_id: i.id,
        item_name: i.name,
        price: i.price,
        quantity: i.qty,
      })),
    });
  }
  if (window.fbq) {
    fbq(
      "track",
      "Purchase",
      {
        value: order.total,
        currency: "BDT",
        content_type: "product",
        content_ids: order.items.map((i) => i.id),
      },
      { eventID: order.orderId }
    );
  }
}

// Messenger clicks
document.addEventListener("click", (e) => {
  if (!e.target.closest('a[href^="https://m.me/"]')) return;
  if (window.gtag) gtag("event", "contact", { method: "messenger" });
  if (window.fbq) fbq("track", "Contact");
});
