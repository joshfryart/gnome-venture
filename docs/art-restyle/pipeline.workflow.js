export const meta = {
  name: 'art-restyle-pipeline',
  description: 'Restyle one art family: Sonnet draft, 3 Opus passes, Fable final, one Fable gate per family batch',
  whenToUse: 'Run once per family from docs/ART-RESTYLE-PLAN.md. args: {family, tier, batch, gateEvery, designs}',
  phases: [
    { title: 'Draft', detail: 'spec + flat generator code', model: 'sonnet' },
    { title: 'Form + light', detail: 'volumes, bands, key light, AO', model: 'opus' },
    { title: 'Detail', detail: 'faces, materials, glow-spill', model: 'opus' },
    { title: 'Consistency', detail: 'lineup, props, 100/50/25%, staging', model: 'opus' },
    { title: 'Final polish', detail: 'texture + polish, full tier only', model: 'fable' },
    { title: 'Gate', detail: 'one review per family batch', model: 'fable' },
    { title: 'Redo', detail: 'one bounded fix round', model: 'opus' },
  ],
}

// args: { family: 'npc-sprites', tier: 'full' | 'short', batch: 3, gateEvery: 30,
//         designs: [{ id, canvas, files: [...], hint }] }
const A = args || {}
const family = A.family
const tier = A.tier || 'full'
const size = A.batch || 3
const gateEvery = A.gateEvery || 30
const designs = A.designs || []
if (!family || !designs.length) throw new Error('args.family and args.designs are required')

const root = `art-restyle/${family}`
const DIR = { p0: `${root}/pass0-draft`, p1: `${root}/pass1-form-light`, p2: `${root}/pass2-detail`, p3: `${root}/pass3-consistency`, p4: `${root}/pass4-final` }
const T = 'docs/art-restyle'

const RESULT = {
  type: 'object',
  properties: {
    batch: { type: 'string' },
    done: { type: 'array', items: { type: 'string' } },
    failed: { type: 'array', items: { type: 'object', properties: { id: { type: 'string' }, reason: { type: 'string' } }, required: ['id', 'reason'] } },
    notes: { type: 'string' },
  },
  required: ['batch', 'done', 'failed'],
}
const GATE = {
  type: 'object',
  properties: {
    pass: { type: 'boolean' },
    redo: { type: 'array', items: { type: 'object', properties: { id: { type: 'string' }, fromPass: { type: 'string' }, fix: { type: 'string' } }, required: ['id', 'fix'] } },
    familyFaults: { type: 'array', items: { type: 'string' } },
    notes: { type: 'string' },
  },
  required: ['pass', 'redo'],
}

function chunk(list, n) {
  const out = []
  for (let i = 0; i < list.length; i += n) out.push(list.slice(i, i + n))
  return out
}
function tag(i) { return String(i + 1).padStart(2, '0') }

// One agent = one pass over one batch. The template file holds the rules and acceptance checks.
function run(template, model, phaseTitle, list, i, inDir, outDir, extra) {
  if (!list.length) return Promise.resolve({ batch: tag(i), done: [], failed: [] })
  return agent(
    `Read ${T}/${template} and follow it exactly.\n` +
    `FAMILY=${family}\nBATCH=${tag(i)}\n` +
    `DESIGNS=${JSON.stringify(list)}\n` +
    (inDir ? `IN=${inDir}\n` : '') + `OUT=${outDir}\n` +
    (extra || '') +
    `Do not install into game/. Do not git commit. Return the result object the template names.`,
    { model, phase: phaseTitle, label: `${phaseTitle} ${family} ${tag(i)}`, schema: RESULT }
  )
}
// Carry only the designs the last pass finished; keep a note of the rest.
const dropped = []
function keep(prev, list) {
  if (!prev) return []
  for (const f of prev.failed || []) dropped.push(f)
  const ok = new Set(prev.done || [])
  return list.filter(d => ok.has(d.id))
}

const batches = chunk(designs, size)
log(`${family}: ${designs.length} designs, ${batches.length} batches of ${size}, tier ${tier}`)

const stages = [
  (b, _o, i) => run('pass-draft.md', 'sonnet', 'Draft', b, i, null, DIR.p0).then(r => ({ list: keep(r, b) })),
]
if (tier === 'full') {
  stages.push((s, _o, i) => run('pass-1-form-light.md', 'opus', 'Form + light', s.list, i, DIR.p0, DIR.p1).then(r => ({ list: keep(r, s.list) })))
  stages.push((s, _o, i) => run('pass-2-detail.md', 'opus', 'Detail', s.list, i, DIR.p1, DIR.p2).then(r => ({ list: keep(r, s.list) })))
} else {
  // short tier: passes 1 and 2 in one Opus agent
  stages.push((s, _o, i) => run('pass-1-form-light.md', 'opus', 'Form + light', s.list, i, DIR.p0, DIR.p2,
    `Then, in the same run, also do ${T}/pass-2-detail.md on your own output and write it to OUT.\n`).then(r => ({ list: keep(r, s.list) })))
}
stages.push((s, _o, i) => run('pass-3-consistency.md', 'opus', 'Consistency', s.list, i, DIR.p2, DIR.p3).then(r => ({ list: keep(r, s.list) })))
if (tier === 'full') {
  stages.push((s, _o, i) => run('pass-fable-final.md', 'fable', 'Final polish', s.list, i, DIR.p3, DIR.p4).then(r => ({ list: keep(r, s.list) })))
}

const out = await pipeline(batches, ...stages)
const finished = out.filter(Boolean).flatMap(s => s.list)
const lastDir = tier === 'full' ? DIR.p4 : DIR.p3
log(`${finished.length}/${designs.length} designs through the passes; ${dropped.length} dropped`)

// Fable gate: one agent per gateEvery designs, reads contact sheets only. Barrier on purpose: the gate needs the whole family batch.
const gates = (await parallel(chunk(finished, gateEvery).map((g, i) => () =>
  agent(
    `Read ${T}/review-gate.md and follow it exactly.\nFAMILY=${family}\n` +
    `IDS=${JSON.stringify(g.map(d => d.id))}\nSHEETS=${lastDir}/sheet*.png\nREPORTS=${DIR.p3}/report*.md\n` +
    `Review from the sheets. Do not edit anything.`,
    { model: 'fable', phase: 'Gate', label: `Gate ${family} ${tag(i)}`, schema: GATE }
  )
))).filter(Boolean)

const redo = gates.flatMap(g => g.redo || [])
const faults = gates.flatMap(g => g.familyFaults || [])

// One bounded redo round on Opus. No second gate: the owner reviews the sheet.
let redone = []
if (redo.length) {
  const byId = new Map(finished.map(d => [d.id, d]))
  const fixes = redo.filter(r => byId.has(r.id)).map(r => ({ ...byId.get(r.id), fix: r.fix }))
  redone = (await parallel(chunk(fixes, size).map((b, i) => () =>
    run('pass-3-consistency.md', 'opus', 'Redo', b, i, lastDir, lastDir,
      `This is a redo. Apply each design's "fix" line first (use pass-1 or pass-2 rules as needed), then the checks.\n` +
      (faults.length ? `Family faults to fix in the generator: ${JSON.stringify(faults)}\n` : ''))
  ))).filter(Boolean)
}

return {
  family, tier,
  designs: designs.length,
  finished: finished.map(d => d.id),
  dropped,
  gatePassed: gates.length > 0 && gates.every(g => g.pass),
  redo, familyFaults: faults,
  redone: redone.flatMap(r => r.done || []),
  next: `Owner reviews ${lastDir}/sheet*.png, then: python3 tools/restyle/install.py ${family} --check && python3 tools/restyle/install.py ${family}`,
}
