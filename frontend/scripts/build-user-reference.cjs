// Compile the captured original utility configuration; never import prototype auth code.
const fs = require('node:fs')
const path = require('node:path')
const postcss = require('postcss')
const tailwind = require('tailwindcss-reference')
const directory = path.resolve(__dirname, '../src/features/user/auth/reference')
const source = require(path.join(directory, 'source.json'))

async function compile(name, scoped) {
  const record = source[name]
  const config = { ...record.config, content: [{ raw: record.classes + ' ' + source.navbarClasses }], plugins: name === 'register' ? [require('@tailwindcss/forms')] : [] }
  const utilities = await postcss([tailwind(config)]).process('@tailwind base;@tailwind components;@tailwind utilities;', { from: undefined })
  const original = [utilities.css, fs.readFileSync(path.join(directory, name + '.css'), 'utf8'), fs.readFileSync(path.join(directory, 'buttons.css'), 'utf8'), fs.readFileSync(path.join(directory, 'dark-mode.css'), 'utf8')].join('\n')
  if (!scoped) return original
  const root = `.user-auth-root.reference-${name}`
  const tree = postcss.parse(original)
  tree.walkRules(rule => {
    if (rule.parent.type === 'atrule' && /keyframes$/.test(rule.parent.name)) return
    rule.selectors = rule.selectors.flatMap(selector => {
      if (selector.startsWith('html.dark')) {
        const rest = selector.slice(9).trim().replace(/^body\b/, '').trim()
        if (!rest) return [`.dark ${root}`]
        return [`.dark ${root} ${rest}`, ...(/^[.#[:]/.test(rest) ? [`.dark ${root}${rest}`] : [])]
      }
      if (['html', ':host', 'body', ':root'].includes(selector)) return [root]
      const variants = [`${root} ${selector}`]
      if (/^[.#[:]/.test(selector)) variants.push(root + selector)
      return variants
    })
  })
  return tree.toString()
}

async function main() {
  const styles = await Promise.all(['login', 'register'].map(name => compile(name, true)))
  fs.writeFileSync(path.join(directory, 'compiled.css'), '/* Generated from the original reference snapshots by scripts/build-user-reference.cjs. */\n' + styles.map(style => style.replace(/[\t ]+$/gm, '').trimEnd()).join('\n') + '\n')
}
if (require.main === module) main().catch(error => { console.error(error); process.exit(1) })
module.exports = { compile }
