(() => {
  const { analyticsOrigin, measurementId } = document.currentScript.dataset;
  if (location.origin !== analyticsOrigin) {
    return;
  }

  window.dataLayer = window.dataLayer || [];
  function gtag() {
    window.dataLayer.push(arguments);
  }
  gtag('js', new Date());
  gtag('config', measurementId, { page_location: location.origin + location.pathname });

  const tag = document.createElement('script');
  tag.async = true;
  tag.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(measurementId);
  document.head.append(tag);
})();
