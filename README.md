# Tauricons

![GitHub Repo stars](https://img.shields.io/github/stars/mouradsme/tauricons?style=social) ![GitHub License](https://img.shields.io/github/license/mouradsme/tauricons) ![Website](https://img.shields.io/website?url=https%3A%2F%2Ftauricons.wasmer.app)

Generate all the icons your **Tauri desktop app** needs from a single image — **instantly** and **cross-platform**.

**Go try it here:** [https://tauricons.wasmer.app](https://tauricons.wasmer.app)

---

## 🚀 Features

* Automatically generates all Tauri-required icon sizes
* Supports **PNG**, **ICO** (Windows), and **ICNS** (macOS)
* Works entirely in the browser, no installation required
* Download ready-to-use icons for your `src-tauri/icons` folder

---

## 📸 Tauricons

![Tauricons]([https://raw.githubusercontent.com/mouradsme/tauricons/main/demo/demo.gif](https://raw.githubusercontent.com/mouradsme/tauricons/master/preview.png)(https://raw.githubusercontent.com/mouradsme/tauricons/master/preview.png))

> Upload a base icon and instantly download a full icon pack ready for Tauri apps.

---

## 🛠 How to Use

1. Open [Tauricons](https://tauricons.wasmer.app)
2. Upload your base image (recommended **512×512 or larger**)
3. Download the generated icon pack
4. Copy icons into your project folder:

```bash
src-tauri/icons/
```

5. Update `tauri.conf.json` to reference the icons:

```json
"bundle": {
  "icon": [
    "icons/32x32.png",
    "icons/128x128.png",
    "icons/128x128@2x.png",
    "icons/icon.icns",
    "icons/icon.ico"
  ]
}
```

---

## 📦 Generated Files

Typical files included:

* `32x32.png`
* `128x128.png`
* `128x128@2x.png`
* `icon.ico` (Windows)
* `icon.icns` (macOS)

---

## ⚡ Why Tauricons?

Tauri requires multiple icon sizes and formats for different OS platforms. Tauricons makes this **pain-free**:

* Save time generating icons manually
* Ensure your app looks **native** on Windows, macOS, and Linux
* Works in-browser — no Rust or Node setup needed

---

## 🔗 Built With

* PHP8
* Web technologies: HTML, CSS, JS

---

## 📄 License

MIT © [Mourad Bousserouel](https://github.com/mouradsme)
