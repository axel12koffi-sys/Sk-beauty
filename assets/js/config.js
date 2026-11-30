/* =========================================================
   SK Beauty — CONFIGURATION
   Prix affichés sur l'accueil et liens de la boutique.
   Les prestations réservables se gèrent dans l'espace salon (/espace/admin).
   ========================================================= */
window.SK_CONFIG = {

  /* ---------- BOUTIQUE ----------
     Un lien de paiement par produit (Stripe > Liens de paiement).
     La prise de rendez-vous se fait dans /espace (voir espace/README-INSTALLATION.md). */
  productLinks: {
    huile: "",
    chantilly: ""
  },

  /* ---------- CATALOGUE ----------
     price : texte affiché (ex. "dès 120 $"). Laisser "" pour masquer. Prix en CAD. */
  catalogue: {
    femmes: {
      label: "Femmes",
      styles: [
        { name: "Knotless braids", price: "160 – 250 $" },
        { name: "Box braids · Tresses", price: "100 – 280 $" },
        { name: "Micro twists · Vanilles", price: "dès 150 $" },
        { name: "Cornrows · Tresses collées", price: "dès 80 $" },
        { name: "Demi-rasta", price: "dès 150 $" },
        { name: "Chignon avec frontal", price: "dès 100 $" },
        { name: "Défaire les tresses", price: "dès 40 $" },
        { name: "Pose de perruque", price: "50 $" },
        { name: "Resserrage de micro locs", price: "100 – 200 $" },
        { name: "Resserrage de locs", price: "150 $" }
      ]
    },
    enfants: {
      label: "Enfants",
      styles: [
        { name: "Tresses simples", price: "dès 40 $" },
        { name: "Cornrows (tresses collées)", price: "dès 50 $" },
        { name: "Tresses avec rajouts", price: "dès 80 $" },
        { name: "Twists (vanilles)", price: "dès 70 $" },
        { name: "Box braids", price: "dès 80 $" },
        { name: "Coiffures avec perles", price: "dès 50 $" },
        { name: "Freestyle", price: "dès 60 $" }
      ]
    },
    hommes: {
      label: "Hommes",
      styles: [
        { name: "Tresses (braids)", price: "dès 60 $" },
        { name: "Cornrows", price: "dès 60 $" },
        { name: "Freestyle", price: "dès 75 $" },
        { name: "Box braids", price: "dès 100 $" },
        { name: "Tresses avec rajouts", price: "dès 80 $" },
        { name: "Twists (vanilles)", price: "dès 75 $" },
        { name: "Locks (dreads)", price: "dès 100 $" }
      ]
    }
  },

  lengths: ["Courte", "Épaules", "Mi-dos", "Taille", "Longue (fesses)"],
  sizes: ["Petites", "Moyennes", "Grosses"],
  hairOptions: [
    { label: "Fournies par le salon", sub: "Supplément selon la coiffure" },
    { label: "J'apporte mes mèches", sub: "Quantité confirmée par le salon" },
    { label: "Sans rajouts", sub: "Sur cheveux naturels" }
  ],
  extras: ["Défaire mes tresses actuelles", "Ajout de perles ou accessoires"],

  /* ---------- RÉSEAUX ---------- */
  instagramUrl: "https://www.instagram.com/sk___beauty20/"
};
