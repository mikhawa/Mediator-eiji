/*
 * Mesure d'audience Matomo (matomo.cf2m.tech, site n° 6), chargée par templates/_partials/matomo.html.twig
 * sur le site et le back-office, en production seulement. Script classique (pas un module) dans un fichier :
 * aucun script en ligne dans les gabarits (FrontAssetsTest).
 */
var _paq = window._paq = window._paq || [];
/* tracker methods like "setCustomDimension" should be called before "trackPageView" */
/* Back-office : adresse sans ses paramètres, une recherche (?query=…) peut contenir l'email d'un client. */
if (/^\/admin(\/|$)/.test(window.location.pathname)) {
  _paq.push(['setCustomUrl', window.location.origin + window.location.pathname]);
}
_paq.push(['trackPageView']);
_paq.push(['enableLinkTracking']);
(function() {
  var u="//matomo.cf2m.tech/";
  _paq.push(['setTrackerUrl', u+'matomo.php']);
  _paq.push(['setSiteId', '6']);
  var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
  g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
})();
