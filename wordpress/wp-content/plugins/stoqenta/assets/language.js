(() => {
  "use strict";
  const dictionaries = {
    en: {},
    hi: {
      "Overview": "सारांश", "Add": "जोड़ें", "Move stock": "स्टॉक बदलें", "Inventory": "इन्वेंटरी",
      "Language": "भाषा", "Customer credit": "ग्राहक उधारी", "Save udhari": "उधारी सहेजें",
      "Stock in": "स्टॉक अंदर", "Stock out": "स्टॉक बाहर", "Confirm movement": "स्टॉक बदलाव पक्का करें",
      "Current inventory": "वर्तमान इन्वेंटरी", "Reports & sync": "रिपोर्ट और सिंक", "Exports and offline status": "एक्सपोर्ट और ऑफलाइन स्थिति",
      "Product": "प्रोडक्ट", "Quantity / weight": "मात्रा / वजन", "Reason": "कारण", "Amount": "राशि",
      "Due date": "देय तारीख", "Phone": "फोन", "Customer": "ग्राहक", "New customer": "नया ग्राहक",
      "Credit given": "उधार दिया", "Payment received": "भुगतान मिला", "Supplier purchase": "सप्लायर खरीद",
      "Save purchase": "खरीद सहेजें", "Add supplier": "सप्लायर जोड़ें", "Live balances": "लाइव स्टॉक",
      "English": "अंग्रेज़ी", "Hindi": "हिंदी", "Odia": "ओड़िया"
    },
    or: {
      "Overview": "ସାରାଂଶ", "Add": "ଯୋଡନ୍ତୁ", "Move stock": "ଷ୍ଟକ୍ ବଦଳାନ୍ତୁ", "Inventory": "ଇନ୍ଭେଣ୍ଟରି",
      "Language": "ଭାଷା", "Customer credit": "ଗ୍ରାହକ ଉଧାରୀ", "Save udhari": "ଉଧାରୀ ସଂରକ୍ଷଣ କରନ୍ତୁ",
      "Stock in": "ଷ୍ଟକ୍ ଭିତରେ", "Stock out": "ଷ୍ଟକ୍ ବାହାରେ", "Confirm movement": "ଷ୍ଟକ୍ ପରିବର୍ତ୍ତନ ନିଶ୍ଚିତ କରନ୍ତୁ",
      "Current inventory": "ବର୍ତ୍ତମାନ ଇନ୍ଭେଣ୍ଟରି", "Reports & sync": "ରିପୋର୍ଟ ଏବଂ ସିଙ୍କ", "Exports and offline status": "ଏକ୍ସପୋର୍ଟ ଏବଂ ଅଫ୍‌ଲାଇନ୍ ସ୍ଥିତି",
      "Product": "ପ୍ରୋଡକ୍ଟ", "Quantity / weight": "ପରିମାଣ / ଓଜନ", "Reason": "କାରଣ", "Amount": "ରାଶି",
      "Due date": "ଦେୟ ତାରିଖ", "Phone": "ଫୋନ୍", "Customer": "ଗ୍ରାହକ", "New customer": "ନୂଆ ଗ୍ରାହକ",
      "Credit given": "ଉଧାର ଦିଆଗଲା", "Payment received": "ପେମେଣ୍ଟ ମିଳିଲା", "Supplier purchase": "ସପ୍ଲାୟର କିଣା",
      "Save purchase": "କିଣା ସଂରକ୍ଷଣ କରନ୍ତୁ", "Add supplier": "ସପ୍ଲାୟର ଯୋଡନ୍ତୁ", "Live balances": "ଲାଇଭ୍ ଷ୍ଟକ୍",
      "English": "ଇଂରାଜୀ", "Hindi": "ହିନ୍ଦୀ", "Odia": "ଓଡ଼ିଆ"
    }
  };
  const remember = new WeakMap();
  const apply = (locale) => {
    const dictionary = dictionaries[locale] || dictionaries.en;
    document.documentElement.lang = locale === "or" ? "or" : locale;
    document.querySelectorAll("body *").forEach((element) => {
      if (element.children.length !== 0) return;
      const original = remember.get(element) ?? element.textContent.trim();
      if (!remember.has(element)) remember.set(element, original);
      if (dictionary[original]) element.textContent = dictionary[original];
      else if (locale === "en" && original) element.textContent = original;
    });
  };
  window.StoqentaLanguage = { apply, dictionaries };
  document.addEventListener("DOMContentLoaded", () => {
    const select = document.querySelector("#stq-language");
    if (!select) return;
    const locale = localStorage.getItem("stoqenta_language") || "en";
    select.value = locale;
    apply(locale);
  });
})();
