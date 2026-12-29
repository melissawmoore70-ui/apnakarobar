# Apna Karobar – Node.js server

Ye server wahi website files serve karta hai jo root folder mein hain (customer panel `index.html`, admin panel `64444/`, `assets/`, `icons/`). Design aur content mein koi change nahi hai.

## Kya karta hai
- **Compression:** brotli / gzip, memory mein cache hota hai.
- **Cache:** HTML, JSON, `sw.js` kabhi cache nahi hote. Assets aur icons 1 din tak cache hote hain.
- **ETag / 304:** agar file nahi badli to browser ko dobara download nahi karna parta.
- **Routing:** `.htaccess` ke rules jaisa. `/64444` admin panel, aur baaqi unknown routes customer panel par jatay hain.
- **`/api/*`:** PHP backend par forward hota hai (`PHP_BACKEND_URL`).
- **Security:** `api/*.php`, `database.sql`, dotfiles (`.git`, `.ssh`), `node-server/` aur `uploads/` kabhi public nahi hote.

## Chalane ka tareeqa

```bash
cd node-server
PORT=3000 PHP_BACKEND_URL=https://yourdomain.com npm start
```

- `PORT` – default `3000`.
- `PHP_BACKEND_URL` – wo domain jahan `api/*.php` chal rahi hai (PHP hosting). Ye zaroori hai, warna `/api` requests 503 dengi.

## Zaroori note
Node.js PHP ko nahi chalata. Database wali API (`api/*.php`) abhi bhi PHP host par hi chalegi, aur Node server us tak requests forward karega. Agar aap sab kuch Node par chahte hain to API ko Node mein dobara likhna hoga (ye alag kaam hai).

## Requirements
- Node.js 18 ya is se naya (koi npm package nahi, sirf built-in modules).
