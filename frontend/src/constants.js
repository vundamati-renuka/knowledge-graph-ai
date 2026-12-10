// Shared labels and colours, so the graph, legend and panels always match.

export const STATUSES = {
  not_started: { label: 'Not started', color: '#69b1ff', tag: 'blue' },
  learning:    { label: 'Learning',    color: '#ffc53d', tag: 'gold' },
  mastered:    { label: 'Mastered',    color: '#73d13d', tag: 'green' },
}

export const RELATIONS = {
  PREREQUISITE_OF: { label: 'must be learned before', short: 'Prerequisite', color: '#ff7a45', dash: null,   arrow: true },
  PART_OF:         { label: 'is part of',             short: 'Part of',      color: '#b37feb', dash: null,   arrow: true },
  USES:            { label: 'uses',                   short: 'Uses',         color: '#36cfc9', dash: [4, 3], arrow: true },
  ALTERNATIVE_TO:  { label: 'is an alternative to',   short: 'Alternative',  color: '#f759ab', dash: [2, 3], arrow: false },
  RELATED_TO:      { label: 'is related to',          short: 'Related',      color: 'rgba(255,255,255,0.45)', dash: [1, 3], arrow: false },
}

export const relationOptions = Object.entries(RELATIONS).map(([value, r]) => ({
  value,
  label: `${r.short} — "${r.label}"`,
}))
