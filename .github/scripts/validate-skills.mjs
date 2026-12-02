#!/usr/bin/env node
// Validates every skills/<name>/SKILL.md against this repo's format (see CLAUDE.md).
//
// Replaces vendor/wordpress/eval/harness/run.mjs for this repo: that harness
// requires every skill's compatibility line to name "WordPress 6.9" and
// "PHP 7.2.24" (upstream's own contract) and checks for upstream's
// wp-project-triage script, so it can never pass on skills authored here.
//
// Usage: node .github/scripts/validate-skills.mjs [skills-dir]

import fs from "node:fs";
import path from "node:path";

const REQUIRED_SECTIONS = [
	"When to use",
	"Inputs required",
	"Procedure",
	"Verification",
	"Failure modes",
	"Escalation",
];

const skillsRoot = path.resolve(process.argv[2] ?? "skills");
const errors = [];
const fail = (skill, msg) => errors.push(`${skill}: ${msg}`);

function parseFrontmatter(md) {
	const lines = md.split("\n");
	if (lines[0]?.trim() !== "---") return null;
	const end = lines.findIndex((l, i) => i > 0 && l.trim() === "---");
	if (end === -1) return null;
	const fm = {};
	for (const line of lines.slice(1, end)) {
		// Top-level "key: value" only; nested metadata is checked by check-skill-versions.mjs.
		const m = line.match(/^([A-Za-z0-9_-]+)\s*:\s*(.*?)\s*$/);
		if (m) fm[m[1]] = m[2].replace(/^"(.*)"$/, "$1").replace(/^'(.*)'$/, "$1");
	}
	return { fm, body: lines.slice(end + 1).join("\n") };
}

function nameError(name) {
	if (name.length > 64) return `longer than 64 chars (${name.length})`;
	if (!/^[\p{Ll}\p{Nd}]+(?:-[\p{Ll}\p{Nd}]+)*$/u.test(name))
		return "must be lowercase letters/digits separated by single hyphens";
	return null;
}

function stripCode(md) {
	return md.replace(/^(```|~~~)[\s\S]*?^\1/gm, "").replace(/`[^`\n]*`/g, "");
}

const dirs = fs
	.readdirSync(skillsRoot, { withFileTypes: true })
	.filter((d) => d.isDirectory())
	.map((d) => d.name)
	.sort();

if (dirs.length === 0) {
	console.error(`No skills found under ${skillsRoot}`);
	process.exit(1);
}

for (const dir of dirs) {
	const skillDir = path.join(skillsRoot, dir);
	const skillPath = path.join(skillDir, "SKILL.md");
	if (!fs.existsSync(skillPath)) {
		fail(dir, "missing SKILL.md");
		continue;
	}
	const parsed = parseFrontmatter(fs.readFileSync(skillPath, "utf8"));
	if (!parsed) {
		fail(dir, "missing or unterminated YAML frontmatter");
		continue;
	}
	const { fm, body } = parsed;

	if (!fm.name) fail(dir, "frontmatter 'name' is missing");
	else {
		if (fm.name !== dir) fail(dir, `frontmatter name '${fm.name}' does not match directory`);
		const err = nameError(fm.name);
		if (err) fail(dir, `invalid name: ${err}`);
	}
	if (!fm.description) fail(dir, "frontmatter 'description' is missing");
	else if (fm.description.length > 1024)
		fail(dir, `description is ${fm.description.length} chars (max 1024)`);
	if (!fm.compatibility) fail(dir, "frontmatter 'compatibility' is missing");
	else if (fm.compatibility.length > 500)
		fail(dir, `compatibility is ${fm.compatibility.length} chars (max 500)`);

	// Required sections, in order. Extra sections may sit between them, and a
	// heading may extend a required one ("Verification checklist").
	const headings = stripCode(body)
		.split("\n")
		.filter((l) => /^## /.test(l))
		.map((l) => l.slice(3).trim());
	let cursor = 0;
	for (const section of REQUIRED_SECTIONS) {
		const idx = headings.findIndex(
			(h, i) => i >= cursor && h.toLowerCase().startsWith(section.toLowerCase()),
		);
		if (idx === -1) {
			const anywhere = headings.some((h) => h.toLowerCase().startsWith(section.toLowerCase()));
			fail(dir, anywhere ? `section '## ${section}' is out of order` : `missing section '## ${section}'`);
		} else cursor = idx + 1;
	}

	// Relative links from SKILL.md must resolve.
	for (const [, target] of stripCode(body).matchAll(/\]\(([^)\s]+)(?:\s+"[^"]*")?\)/g)) {
		if (/^([a-z][a-z0-9+.-]*:|#|\/)/i.test(target)) continue;
		const file = decodeURIComponent(target.split("#")[0]);
		if (file && !fs.existsSync(path.join(skillDir, file))) fail(dir, `broken link: ${target}`);
	}
}

if (errors.length) {
	console.error(errors.map((e) => `✗ ${e}`).join("\n"));
	console.error(`\n${errors.length} problem(s) in ${dirs.length} skills.`);
	process.exit(1);
}
console.log(`OK: ${dirs.length} skills passed frontmatter, section, and link checks.`);
