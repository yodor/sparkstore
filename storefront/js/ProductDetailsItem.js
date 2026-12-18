function formatPrice(n) {
    return n.toFixed(2);
}

/**
 *
 * @returns {{}}
 */
function getSelectedVariants()
{
    let result = {};

    //check variants selected
    let variant_groups = document.querySelectorAll(".group.variants");
    variant_groups.forEach((group)=>{
        group.querySelectorAll(".item.variant").forEach((variant)=>{
            let option_name = variant.getAttribute("name");
            let selected_parameter = variant.querySelector(".parameter[selected]");

            if (!selected_parameter) {
                throw new Error(tr("Select an option for %s", option_name));
            }

            result[option_name] = selected_parameter.getAttribute("value");
        })
    });

    //the stock per combination: the chosen one has to be in stock
    const combination = findCombination(result);
    if (combination && !combination.s) {
        throw new Error(tr("This combination is not in stock"));
    }

    return result;
}

/**
 * The combinations of the product with a stock of their own (data-combinations of the variants group):
 * array of {v: {option name: value}, s: 1 in stock / 0}
 * @returns {Array}
 */
function productCombinations() {
    const group = document.querySelector(".group.variants[data-combinations]");
    if (!group) return [];
    try {
        return JSON.parse(group.getAttribute("data-combinations")) || [];
    }
    catch (e) {
        return [];
    }
}

/**
 * The combination of the chosen values '$selected' (option name => value) - null when none
 */
function findCombination(selected) {
    return productCombinations().find((combination) =>
        Object.entries(combination.v).every(([name, value]) => selected[name] === value)) || null;
}

/**
 * The values of the options with combinations that are in stock with the other chosen values: the others marked
 * 'unavailable' (shown crossed, still clickable - the choice of another option may make them available)
 */
function markCombinationStock() {
    const combinations = productCombinations();
    if (combinations.length < 1) return;
    const names = Object.keys(combinations[0].v);
    const selected = {};
    document.querySelectorAll(".group.variants .item.variant").forEach((variant) => {
        const button = variant.querySelector(".parameter[selected]");
        if (button) selected[variant.getAttribute("name")] = button.getAttribute("value");
    });
    document.querySelectorAll(".group.variants .item.variant").forEach((variant) => {
        const name = variant.getAttribute("name");
        if (!names.includes(name)) return;
        variant.querySelectorAll(".parameter").forEach((button) => {
            const value = button.getAttribute("value");
            const available = combinations.some((combination) => combination.s && combination.v[name] === value
                && names.every((other) => other === name || selected[other] === undefined || combination.v[other] === selected[other]));
            button.toggleAttribute("unavailable", !available);
        });
    });

    //the pieces of the chosen combination (when the page shows the stock amount), else the product's
    const stock = document.querySelector(".group.stock_amount .value[data-format]");
    if (!stock) return;
    if (!stock.hasAttribute("data-text")) stock.setAttribute("data-text", stock.textContent);
    const combination = findCombination(selected);
    if (combination && combination.n !== undefined) {
        stock.textContent = (combination.n > 0) ? stock.getAttribute("data-format").replace("%s", combination.n) : stock.getAttribute("data-none");
    }
    else {
        stock.textContent = stock.getAttribute("data-text");
    }
}

/**
 * The values chosen by the address - ?o_<option>=<value> (spaces of the name as '_', the parameters of the list
 * filters and of the feed items of the combinations): each pressed as if clicked
 */
function selectVariantsFromAddress() {
    const params = new URL(window.location).searchParams;
    document.querySelectorAll(".group.variants .item.variant").forEach((variant) => {
        const name = variant.getAttribute("name") || "";
        const value = params.get("o_" + name.replace(/ /g, "_"));
        if (value === null) return;
        const button = Array.from(variant.querySelectorAll(".parameter")).find((item) => item.getAttribute("value") === value);
        if (button) selectVariantParameter(button);
    });
}

function initVariants() {
    selectVariantsFromAddress();
    markCombinationStock();
    //the gallery starts on the page load (ImageSlider) - the photo of a chosen value then
    if (document.readyState !== "complete") window.addEventListener("load", selectVariantsFromAddress, {once: true});
}

if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", initVariants);
else initVariants();
/**
 * A value of an option chosen (its button): the one pressed of its option, its name next to the option; a value with
 * photos shows its photo in the gallery (the photos of the variants carry variant-name / variant-value), a value
 * without photos of an option that has some - the first photo of the product
 * @param elm {HTMLElement}
 */
function selectVariantParameter(elm) {
    let list = elm.closest(".list");
    list.querySelectorAll(".parameter").forEach((item) => {
        item.removeAttribute("selected");
        item.setAttribute("aria-pressed", "false");
    });

    let variant = list.closest(".item.variant");
    const value = elm.getAttribute("value");
    variant.querySelector(".value").textContent = value;

    elm.setAttribute("selected", "");
    elm.setAttribute("aria-pressed", "true");

    updateVariantPrice();
    markCombinationStock();

    const name = variant.getAttribute("name");
    const gallery = document.querySelector(".SellableImageGallery");
    const viewport = gallery?.querySelector(".viewport");
    if (!viewport) return;
    const photos = [...viewport.children];
    const ofOption = photos.filter((photo) => photo.getAttribute("variant-name") === name);
    if (ofOption.length < 1) return;
    const photo = ofOption.find((photo) => photo.getAttribute("variant-value") === value);
    const index = photo ? photos.indexOf(photo) : 0;
    //the dot of the photo moves the slider there (ImageSlider)
    gallery.querySelectorAll(".dots .dot")[index]?.click();
}

/**
 * The price of the product page with the amounts the chosen values add (data-addon of their buttons) - the base
 * prices are data-sell / data-old of the pricing group
 */
function updateVariantPrice() {
    const pricing = document.querySelector(".side_pane .group.pricing[data-sell]");
    if (!pricing) return;
    let addon = 0;
    document.querySelectorAll(".group.variants .parameter[selected][data-addon]").forEach((button) => {
        addon += parseFloat(button.getAttribute("data-addon")) || 0;
    });
    const set = (selector, base) => {
        const amount = pricing.querySelector(selector + " span:last-child");
        if (amount && !isNaN(base)) amount.textContent = formatPrice(base + addon);
    };
    set(".CurrencyLabel.sell", parseFloat(pricing.getAttribute("data-sell")));
    if (pricing.hasAttribute("data-old")) set(".CurrencyLabel.old", parseFloat(pricing.getAttribute("data-old")));
}

function addToCart(conversionID) {



    //TODO check element existance and use value then
    //let stock_amount = parseInt(document.querySelector(".stock_amount .value").innerText);

    // if (stock_amount < 1) {
    //     showAlert("This item is not in stock at the moment");
    //     return;
    // }

    let selected = {};

    //check variants selected

    try {

       selected = this.getSelectedVariants()

    } catch (e) {
        showAlert(e.message);
        return;
    }


    // Usage
    let encoded = bytesToBase64(new TextEncoder().encode(JSON.stringify(selected)));


    let current_url = new URL(window.location.href);
    let prodID = document.querySelector(".ProductDetailsItem")?.getAttribute("productID");

    if (conversionID) {
        document.sparkGTM.emitConversion(conversionID);
    }

    //the cart of the checkout module takes changes only by POST
    const form = document.createElement("form");
    form.method = "post";
    form.action = document.Spark.LOCAL + "/checkout/cart";
    for (const [name, value] of Object.entries({cart: "add", prodID: prodID, variant: encoded})) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }
    document.body.appendChild(form);
    form.submit();

}

function base64ToBytes(base64) {
    const binString = atob(base64);
    return Uint8Array.from(binString, (m) => m.codePointAt(0));
}

function bytesToBase64(bytes) {
    const binString = Array.from(bytes, (x) => String.fromCodePoint(x)).join("");
    return btoa(binString);
}


function showNotifyInstockForm() {
    let notify_dialog = new JSONFormDialog();
    notify_dialog.setTitle(tr("Notify me when in stock"));
    notify_dialog.setResponder("NotifyInstockFormResponder");
    notify_dialog.show();
}

function showProductQueryForm() {
    let query_dialog = new JSONFormDialog();
    query_dialog.setTitle(tr("Query"));
    query_dialog.setResponder("QueryProductFormResponder");
    query_dialog.show();
}

function showOrderProductForm() {

    let selected_variants = {};

    try {
        selected_variants = this.getSelectedVariants();

    } catch (e) {
        showAlert(e.message);
        return;
    }

    let order_dialog = new JSONFormDialog();
    order_dialog.setTitle(tr("Fast order"));
    order_dialog.setResponder("OrderProductFormResponder");

    const keys = Object.keys(selected_variants);
    keys.forEach((key) => {
        order_dialog.getJSONRequest().addPostParameter("variant[]", key + ": " + selected_variants[key]);
    });

    order_dialog.show();
}

/**
 *
 * @param phone {string}
 * @param conversionID {string} AW-CONVERSION_ID/CONVERSION_LABEL
 */
function initiateCall(phone, conversionID) {

    //GA4: a call is a lead
    gtag('event', 'generate_lead', {lead_type: 'phone'});

    if (conversionID) {
        document.sparkGTM.emitConversion(conversionID);
    }

    // Remove any non-digit characters except + (E.164 format is safest)
    const cleaned = phone.replace(/[^\d+]/g, '');

    // Option A: Most compatible
    window.location.href = `tel:${cleaned}`;


    // gtag("event", "conversion", {
    //     send_to: "AW-XXX/LABEL",
    //     value: 50,
    //     currency: "EUR",
    //     user_data: { email: "user@example.com" },
    // });
}