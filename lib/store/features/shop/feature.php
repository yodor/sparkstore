<?php
/**
 * The shop: the cart and the checkout, the client accounts (login, profile, orders), the orders and the clients in
 * the admin, the delivery settings and the courier offices, the order and account mails.
 * The data model (orders, cart, delivery, couriers) stays in the store library; its tables are the shop's: a catalog
 * deployment does not create them (beans).
 */
return new Feature(
    id: "shop",
    title: "Shop",
    layer: "store",
    routes: array("checkout", "account"),
    admin: array("orders", "clients"),
    beans: array("OrdersBean", "OrderItemsBean", "InvoiceDetailsBean", "ClientAddressesBean", "PasswordResetsBean",
                 "CourierAddressesBean", "CourierOfficesBean"),
);
