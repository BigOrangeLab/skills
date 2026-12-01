# Installing content-pull

## Option A — run without installing (recommended for one-off use)

```bash
npx github:bigorangelab/content-pull https://example.com
```

## Option B — clone and run directly

```bash
git clone https://github.com/bigorangelab/content-pull
cd content-pull
npm install
node index.js https://example.com
```

## Option C — install globally

```bash
npm install -g github:bigorangelab/content-pull
content-pull https://example.com
```

## Requirements

- Node.js 18 or later to run (`node --version` to check). Use a maintained LTS (22 or 24): Node.js 18 and 20 are end-of-life. Working on the repo itself (`npm install` for ESLint) needs Node.js 20.19+ or 22.13+.
- Network access to the target WordPress site's REST API
