# CloudCart User Guide

Welcome to **CloudCart.co.uk**! This guide explains how to browse, search, shop, secure your account, track orders, and manage the store as an administrator.

> **Demo Notice:** CloudCart uses a **simulated checkout**. It never asks for real payment card details and never takes real money. Please avoid entering real personal addresses or sensitive data in public assessment demos.

---

## 1. Exploring the Storefront

When you open CloudCart (`home.php`), you can browse products in several ways:

- **Top Navigation Bar:** Jump straight to **All Departments**, **Today’s Lightning Deals**, or individual categories (**Computing**, **Gaming**, **Audio**, **Wearables**, **Photography**, **Accessories**, **Home**).
- **Hero Spotlight & Department Grid:** Click any featured deal or department card to jump straight to that category.
- **Lightning Deals Strip:** Browse highlighted products with discount percentages, customer ratings, and quick **Add to Basket** buttons.

---

## 2. Finding Products with Smart Search

CloudCart’s search works from both the **top header search bar** and the **catalogue filter bar**:

- **Live Suggestions:** Click into the top search bar to see **Popular UK Tech Searches** and **Quick Price Filters**. As you type 2 or more characters, matching products appear immediately with prices, stock status, and direct links.
- **Department & Budget Filters:** Narrow results using the department selector (`All Tech`, `Computing`, `Gaming`, etc.), the **Budget** dropdown (`Any £`, `Under £100`, `Under £200`, `Under £500`), the **In Stock** checkbox, and the **Sort by** menu (`Best Match & Featured`, `Price: Low to High`, `Price: High to Low`, `Name: A to Z`).
- **Smart Related-Product Fallback:** If you type a plural, slight typo, or an item we don't stock directly (for example `mice`, `pc`, `gpu`, `iphone`, or `airpods`), CloudCart automatically surfaces the closest **related products** with a **Smart Match** banner instead of showing an empty page.

---

## 3. Product Pages, Wish List & Shopping Basket

Click any product to open its detail page (`product.php`), where you can:

- Inspect full specifications, discount savings, UK delivery eligibility, stock availability, and verified rating breakdown.
- Click **Add to Basket** to add the item to your shopping bag.
- Click **Add to Wish List** *(when signed in)* to save the item under **Your Account → Favourites**.

Click the **Basket** icon in the top-right corner (`cart.php`) at any time to:
- Increase or decrease item quantities (automatically capped to available stock).
- Remove items from your bag.
- Review your live subtotal and delivery fee:
  - **Orders under £100:** £4.95 Standard Tracked UK Delivery
  - **Orders £100 or more:** **FREE** Next-Day UK Delivery

---

## 4. Creating an Account & Securing Sign-In

### Register & Sign In
1. Click **Create Account** (`register.php`), enter your name, email address, and a password of **at least 12 characters**.
2. To return later, click **Account & Lists** (`login.php`) and sign in with your email and password.
3. If Microsoft Entra ID is configured on the deployment, you can also sign in with a Microsoft account or link it from **Account & Security**.

### Turning On Authenticator-App MFA (Recommended)
1. Sign in and open **Account & Security** (`account.php#security`).
2. Start **Multi-Factor Authentication (MFA)** setup to generate a secret key for any standard TOTP authenticator app (such as Microsoft Authenticator, Google Authenticator, or Authy).
3. Enter the current **6-digit code** from your app to confirm.
4. Once enabled, every future password or Microsoft sign-in will prompt for a fresh 6-digit code. You can disable MFA anytime from **Account & Security** using your password or a current authenticator code.

---

## 5. Placing a Demo Order & Viewing Digital Receipts

1. Open your **Basket** (`cart.php`) while signed in.
2. Enter a demo **Delivery name** and **Delivery address** and click to complete your demo order.
3. CloudCart reserves stock inside a database transaction, records the order, and opens the **Order Confirmation** page (`success.php`).
4. When the CloudCart Python Azure Function is connected, you will also see an **Azure Function verified** **Serverless Digital Receipt** panel displaying:
   - Your unique receipt reference (`RCP-CC-...`)
   - Dispatch tier (**Free Next-Day UK Dispatch** or **Standard Tracked UK Dispatch**)
   - Estimated dispatch date (next business day)
   - Included UK VAT (20%) breakdown and itemised line totals
   - UTC processing timestamp

*(If the Azure Function is temporarily unavailable or not configured locally, your order is still safely recorded and confirmed — checkout is never blocked.)*

---

## 6. Tracking Your Orders

Open **Returns & Orders** (`account.php#orders-title`) to view all recent orders and their 4-stage progress bar:

1. **Order received**
2. **Being prepared**
3. **On its way**
4. **Delivered**

This page automatically polls `api/order_status.php` every **20 seconds** and updates progress live without requiring a page reload.

---

## 7. Store Administrator Guide

Administrators see a **Manage Store** button in the top navigation bar leading to **Store Studio** (`admin.php`).

> **How admin access works:** Set the `ADMIN_EMAIL` environment variable / Azure App Service setting to the administrator’s email address. When an account with that email signs in, it is automatically granted store administrator access.

From **Store Studio**, administrators can:
- **Add new products:** Set name, category, GBP price, available stock, description, product photography, and featured status.
- **Edit or archive products:** Update prices/stock or archive/restore items from the public storefront without deleting past order history.
- **Update customer order status:** Change any order between `Order received`, `Being prepared`, `On its way`, and `Delivered` — customers watching their account page will see the status update automatically.

---

## 8. Quick Troubleshooting

- **My layout or styles look outdated after an update:** Press **`Ctrl + F5`** (Windows) or **`Cmd + Shift + R`** (Mac) to perform a hard refresh and clear cached CSS/JS.
- **I can't check out:** Make sure you are signed in (and have completed MFA if enabled) and that both a demo delivery name and address are filled in.
- **I saw a warning that the serverless receipt couldn't be generated:** Your order was still saved normally! Check **Returns & Orders** to view it.
