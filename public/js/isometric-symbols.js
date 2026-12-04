/**
 * IsoSymbols — isometric piping symbols for the SK / SR isometric editor.
 *
 * Every symbol is drawn by us from the drafting conventions of
 *   - ISO 6412-2 (pipelines, isometric projection): 30° axes, symbols drawn
 *     in the isometric plane of the pipe (fig. 11-14), supports as a Y hanger
 *     (fig. 15), reducers as a cone (fig. 14);
 *   - ISO 6412-1: a permanent junction (weld / electrofusion) is a prominent
 *     dot, a detachable (threaded) joint a short stroke across the pipe,
 *     symbols use (about) the flow-line thickness;
 *   - ISO 10628-2 / ISA-5.1: ball valve = bow-tie with a filled ball,
 *     self-actuated pressure regulator = valve body with diaphragm dome and
 *     a downstream sensing line.
 *   - SNI 39 (galvanized steel pipe for gas installations): threaded joints;
 *     SNI 8884 (PE pipe for fuel gas): electrofused, permanent joints.
 * No third-party artwork is copied; every symbol is redrawn from those rules.
 * Sources: ISO 6412-1/-2 samples at cdn.standards.iteh.ai, iso.org/standard/73352,
 * iso.org/standard/73353, iso.org/standard/51841 (ISO 10628-2), ANSI/ISA-5.1.
 *
 * Local symbol coordinates: x runs along the pipe in the flow direction,
 * y is the perpendicular axis of the isometric plane, POSITIVE = "up".
 * A symbol is placed with transform="matrix(u v origin)" so it lies in the
 * correct 30° isometric plane (rendered the same in the browser and DomPDF).
 */
(function (global) {
  'use strict';

  const COS30 = 0.8660254;
  const SIN30 = 0.5;
  const INK = '#111827';
  const STROKE = 1.5; // symbol outline (flow line is 2.4)
  const TICK = 5; // half length of a threaded-joint stroke
  const DOT_R = 2.6; // permanent (welded / electrofused) junction dot

  // World axes: x = East, y = South, z = Up (same as the editor).
  const AXES = {
    E: [1, 0, 0], W: [-1, 0, 0], N: [0, -1, 0], S: [0, 1, 0], UP: [0, 0, 1], DOWN: [0, 0, -1],
  };

  const f1 = (n) => (Math.round(n * 100) / 100).toString();

  /** Screen direction (unit vector, SVG y down) of a world vector. */
  function screenDir(w) {
    const sx = (w[0] - w[1]) * COS30;
    const sy = (w[0] + w[1]) * SIN30 - w[2];
    const m = Math.hypot(sx, sy) || 1;
    return [sx / m, sy / m];
  }

  /**
   * Isometric plane for a pipe running along world vector `w`.
   *  mode 'up'  : the plane holds the pipe and the vertical (a vertical pipe
   *               uses the East axis instead) — valves, meters, regulators.
   *  mode 'flat': the plane holds the pipe and the horizontal perpendicular
   *               (a vertical pipe uses the North axis) — e.g. a tapping saddle
   *               on a buried main.
   */
  function plane(w, mode = 'up') {
    const horizontal = Math.abs(w[2]) < 0.5;
    let perp;
    if (mode === 'flat') perp = horizontal ? [-w[1], w[0], 0] : [0, -1, 0];
    else perp = horizontal ? [0, 0, 1] : [1, 0, 0];
    return { u: screenDir(w), v: screenDir(perp) };
  }

  /** Wrap local markup so it is drawn in plane `p` at screen point (x, y). */
  function place(markup, x, y, p) {
    // Local (a, b) -> screen (x + a*u + b*v); b positive = plane "up".
    return `<g transform="matrix(${f1(p.u[0])} ${f1(p.u[1])} ${f1(p.v[0])} ${f1(p.v[1])} ${f1(x)} ${f1(y)})">${markup}</g>`;
  }

  // ---- primitives (local coordinates) -------------------------------------
  const line = (x1, y1, x2, y2, w = STROKE, extra = '') =>
    `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${INK}" stroke-width="${w}"${extra}/>`;
  const poly = (pts, fill = '#ffffff', w = STROKE) =>
    `<polygon points="${pts}" fill="${fill}" stroke="${INK}" stroke-width="${w}" stroke-linejoin="round"/>`;
  const dot = (x, y, r = DOT_R) => `<circle cx="${x}" cy="${y}" r="${r}" fill="${INK}"/>`;
  const tick = (x, half = TICK) => line(x, -half, x, half, 1.6);
  const bowTie = () => poly('-9,6 -9,-6 0,0') + poly('9,6 9,-6 0,0');

  // Half-disc (diaphragm dome) of radius r sitting on y = base, as a polygon
  // (DomPDF draws polygons reliably; arcs in paths are not needed).
  const dome = (r, base) => {
    const pts = [];
    for (let i = 0; i <= 12; i++) {
      const t = Math.PI - (Math.PI * i) / 12;
      pts.push(`${f1(Math.cos(t) * r)},${f1(base + Math.sin(t) * r)}`);
    }
    return poly(pts.join(' '));
  };

  // ---- symbol bodies (local coordinates, x = flow direction, y up) ---------
  const BODIES = {
    // ISO 6412-2 fig. 11 bow-tie + ISO 10628-2 ball; lever shows quarter-turn handle
    ball_valve: () => bowTie() + dot(0, 0, 2.3) + line(0, 2, 0, 10) + line(0, 10, 8, 10, 2.2),

    // ISA-5.1 / ISO 10628-2 self-actuated pressure reducing regulator:
    // valve body, diaphragm dome, sensing line to the downstream side
    regulator: () => bowTie() + line(0, 0, 0, 7) + dome(6, 7) + line(6, 9, 13, 9, 1, ' stroke-dasharray="2 1.5"')
      + line(13, 9, 13, 1, 1, ' stroke-dasharray="2 1.5"'),

    // Gas meter (MGRT): meter body in the pipe plane with a register dial
    meter: () => poly('-10,-5 10,-5 10,13 -10,13') + `<circle cx="0" cy="5" r="4.6" fill="#ffffff" stroke="${INK}" stroke-width="1.1"/>`
      + line(0, 5, 3, 8, 1.1) + tick(-10) + tick(10),

    // Threaded socket (Sockdraft / coupling): sleeve with a threaded joint at each end
    socket: () => poly('-4,-3.5 4,-3.5 4,3.5 -4,3.5') + tick(-4) + tick(4),

    // Double (hex) nipple: hex body, threaded both ends
    double_nipple: () => poly('-3.5,0 -1.8,3.5 1.8,3.5 3.5,0 1.8,-3.5 -1.8,-3.5') + tick(-7) + tick(7),

    // Union (Coupling MGRT): two thread strokes with the union nut between
    union: () => tick(-3.5) + line(0, -3, 0, 3, 1.6) + tick(3.5),

    // Electrofusion coupler PE: sleeve, permanent (fused) junction dots at both ends
    coupler_pe: () => poly('-5,-3.5 5,-3.5 5,3.5 -5,3.5') + dot(-5, 0, 1.9) + dot(5, 0, 1.9),

    // Transition fitting PE -> steel: open half = PE (fused dot), filled half = steel (thread stroke)
    transition: () => poly('-7,-3.5 7,-3.5 7,3.5 -7,3.5') + poly('0,-3.5 7,-3.5 7,3.5 0,3.5', INK) + dot(-7, 0, 1.9) + tick(9),

    // Pipe clamp / support: strap along the pipe + Y hanger to the wall (ISO 6412-2 fig. 15)
    clamp: () => line(-4, 3.5, 4, 3.5, 1.2) + line(-4, -3.5, 4, -3.5, 1.2) + line(0, 3.5, 0, 9)
      + line(0, 9, -4, 13) + line(0, 9, 4, 13),

    // Hose nipple (Nipel Selang, end of the SK line to the stove hose): thread + barbs
    hose_nipple: () => tick(0) + poly('1,3 6,1.4 6,-1.4 1,-3') + poly('6,3 11,1.4 11,-1.4 6,-3')
      + line(11, 0, 17, 0, 1, ' stroke-dasharray="2 1.5"'),

    // Tapping saddle on the PE main (dashed, not part of the service line); fused outlet
    tapping_saddle: () => '<line x1="0" y1="-14" x2="0" y2="14" stroke="#64748b" stroke-width="2.4" stroke-dasharray="5 3"/>'
      + poly('-3,-7 2.5,-7 2.5,7 -3,7') + dot(2.5, 0),

    // Elbow reduce (cone, ISO 6412-2 fig. 14), drawn on the leg leaving the corner
    reducer: () => poly('3,4.5 11,2.8 11,-2.8 3,-4.5'),

    // Seal tape: consumable, shown only as an icon (not drawn on the pipe)
    seal_tape: () => `<circle cx="0" cy="0" r="7" fill="#ffffff" stroke="${INK}" stroke-width="${STROKE}"/>`
      + `<circle cx="0" cy="0" r="2.8" fill="#ffffff" stroke="${INK}" stroke-width="1.1"/>` + line(7, 0, 13, -4, 1.2),
  };

  /**
   * kind: inline  = sits on the pipe at the node (centred)
   *       corner  = drawn as joint marks on every leg of the node (elbow, tee)
   *       end     = at a pipe end, pointing out of the pipe (hose nipple)
   *       start   = at the start of the service line (tapping saddle)
   *       consumable = icon only
   */
  const CATALOG = {
    ball_valve: { kind: 'inline', body: 'ball_valve', label: 'Ball valve' },
    regulator: { kind: 'inline', body: 'regulator', label: 'Regulator' },
    meter: { kind: 'inline', body: 'meter', label: 'Meter gas (MGRT)' },
    socket: { kind: 'inline', body: 'socket', label: 'Sockdraft / socket ulir' },
    double_nipple: { kind: 'inline', body: 'double_nipple', label: 'Double nipple' },
    union: { kind: 'inline', body: 'union', label: 'Coupling MGRT (union)' },
    coupler_pe: { kind: 'inline', body: 'coupler_pe', label: 'Coupler PE (electrofusion)' },
    transition: { kind: 'inline', body: 'transition', label: 'Transition fitting PE-steel' },
    clamp: { kind: 'inline', body: 'clamp', label: 'Klem pipa / support' },
    hose_nipple: { kind: 'end', body: 'hose_nipple', label: 'Nipel selang' },
    tapping_saddle: { kind: 'start', body: 'tapping_saddle', label: 'Tapping saddle', mode: 'flat' },
    elbow_thread: { kind: 'corner', joint: 'thread', label: 'Elbow 90° ulir' },
    elbow_pe: { kind: 'corner', joint: 'fusion', label: 'Elbow 90° PE' },
    tee: { kind: 'corner', joint: 'thread', label: 'Tee ulir' },
    long_elbow: { kind: 'corner', joint: 'thread', bend: true, label: 'Long elbow' },
    elbow_reduce: { kind: 'corner', joint: 'thread', reducer: true, label: 'Elbow reduce' },
    seal_tape: { kind: 'consumable', body: 'seal_tape', label: 'Seal tape' },
  };

  // Material field (SK / SR form) -> symbol key
  const FIELD_SYMBOL = {
    qty_ball_valve_1_2: 'ball_valve',
    qty_elbow_1_2_galvanis: 'elbow_thread',
    qty_tee_1_2: 'tee',
    qty_sockdraft_galvanis_1_2: 'socket',
    qty_double_nipple_1_2: 'double_nipple',
    qty_elbow_reduce_3_4_1_2: 'elbow_reduce',
    qty_long_elbow_3_4_male_female: 'long_elbow',
    qty_nipel_selang_1_2: 'hose_nipple',
    qty_klem_pipa_1_2: 'clamp',
    qty_seal_tape: 'seal_tape',
    qty_tapping_saddle: 'tapping_saddle',
    qty_coupler_20mm: 'coupler_pe',
    qty_elbow_90x20: 'elbow_pe',
    qty_transition_fitting: 'transition',
    qty_ball_valve_3_4: 'ball_valve',
    qty_regulator_service: 'regulator',
    qty_meter_gas_rumah_tangga: 'meter',
    qty_coupling_mgrt: 'union',
    qty_long_elbow_3_4: 'long_elbow',
    qty_double_nipple_3_4: 'double_nipple',
    qty_klem_pipa: 'clamp',
    qty_sealtape: 'seal_tape',
  };

  const PE_PIPE_FIELD = 'panjang_pipa_pe_20mm_m';

  function forField(field) {
    const key = FIELD_SYMBOL[field];
    return key ? { key, ...CATALOG[key] } : null;
  }

  /** Symbol body drawn in plane p at (x, y). */
  function body(key, x, y, p) {
    const def = CATALOG[key];
    return def && def.body ? place(BODIES[def.body](), x, y, p) : '';
  }

  /**
   * Joint mark on one leg of a corner / tee, `inset` px from the node.
   * `legWorld` is the world direction from the node along the leg.
   * joint: 'fusion' -> dot (permanent junction), 'thread' -> stroke across the pipe.
   */
  function legJoint(joint, nodeX, nodeY, legWorld, inset) {
    const p = plane(legWorld);
    const x = nodeX + p.u[0] * inset;
    const y = nodeY + p.u[1] * inset;
    if (joint === 'fusion') return `<circle cx="${f1(x)}" cy="${f1(y)}" r="${DOT_R}" fill="${INK}"/>`;
    return place(tick(0), x, y, p);
  }

  /**
   * Corner fitting marks for a node.
   * legs: [{ world: [x,y,z] from the node outward, pipeField }]
   */
  function corner(key, nodeX, nodeY, legs, inset = 10) {
    const def = CATALOG[key] || CATALOG.elbow_thread;
    let s = '';
    for (const leg of legs) {
      // The pipe decides the joint: PE is electrofused (dot), steel is threaded (stroke)
      const joint = leg.pipeField ? (leg.pipeField === PE_PIPE_FIELD ? 'fusion' : 'thread') : def.joint;
      s += legJoint(joint, nodeX, nodeY, leg.world, inset);
    }
    if (def.bend && legs.length >= 2) {
      // Long-radius bend (ISO 6412-1 fig. 12 c): the sharp corner is masked white and
      // the pipe is drawn as an arc between the two joints.
      const a = screenDir(legs[0].world);
      const b = screenDir(legs[1].world);
      const ax = f1(nodeX + a[0] * inset), ay = f1(nodeY + a[1] * inset);
      const bx = f1(nodeX + b[0] * inset), by = f1(nodeY + b[1] * inset);
      const pipe = legs[0].pipeField === PE_PIPE_FIELD ? '#b45309' : INK;
      s = `<polyline points="${ax},${ay} ${f1(nodeX)},${f1(nodeY)} ${bx},${by}" fill="none" stroke="#ffffff" stroke-width="4.5"/>`
        + `<path d="M ${ax} ${ay} Q ${f1(nodeX)} ${f1(nodeY)} ${bx} ${by}" fill="none" stroke="${pipe}" stroke-width="2.4"/>` + s;
    }
    if (def.reducer && legs.length >= 1) {
      const leg = legs[legs.length - 1];
      s += place(BODIES.reducer(), nodeX, nodeY, plane(leg.world));
    }
    return s;
  }

  // ---- icons for the palette / BOM list ------------------------------------
  const ICON_PIPE = (x1, y1, x2, y2, color = INK) =>
    `<line x1="${f1(x1)}" y1="${f1(y1)}" x2="${f1(x2)}" y2="${f1(y2)}" stroke="${color}" stroke-width="2" stroke-linecap="round"/>`;

  /** Self-contained <svg> icon (isometric) for a material field or symbol key. */
  function icon(fieldOrKey, size = 28) {
    const key = FIELD_SYMBOL[fieldOrKey] || (CATALOG[fieldOrKey] ? fieldOrKey : null);
    const def = key ? CATALOG[key] : null;
    let s = '';
    const flowE = plane(AXES.E);
    const e = screenDir(AXES.E);

    if (!def) {
      // Pipe run icon (for pipe-length fields)
      const color = fieldOrKey === PE_PIPE_FIELD ? '#b45309' : INK;
      s = ICON_PIPE(-e[0] * 14, -e[1] * 14, e[0] * 14, e[1] * 14, color);
    } else if (def.kind === 'corner') {
      const legs = key === 'tee'
        ? [{ world: AXES.W }, { world: AXES.E }, { world: AXES.UP }]
        : [{ world: AXES.W }, { world: AXES.N }];
      const joint = def.joint === 'fusion' ? PE_PIPE_FIELD : 'steel';
      const ox = 0;
      const oy = key === 'tee' ? 2 : 6;
      const color = def.joint === 'fusion' ? '#b45309' : INK;
      for (const leg of legs) {
        const d = screenDir(leg.world);
        s += ICON_PIPE(ox, oy, ox + d[0] * 15, oy + d[1] * 15, color);
      }
      s += corner(key, ox, oy, legs.map(l => ({ world: l.world, pipeField: joint })), 8);
    } else if (def.kind === 'end') {
      s = ICON_PIPE(-e[0] * 15, -e[1] * 15 - 3, -e[0] * 2, -e[1] * 2 - 3) + body(key, -e[0] * 2, -e[1] * 2 - 3, flowE);
    } else if (def.kind === 'start') {
      s = ICON_PIPE(0, 0, e[0] * 15, e[1] * 15, '#b45309') + body(key, -e[0] * 3, -e[1] * 3, plane(AXES.E, 'flat'));
    } else if (def.kind === 'consumable') {
      s = place(BODIES.seal_tape(), -2, 0, { u: [1, 0], v: [0, -1] });
    } else {
      const color = ['coupler_pe'].includes(key) ? '#b45309' : INK;
      s = ICON_PIPE(-e[0] * 15, -e[1] * 15, e[0] * 15, e[1] * 15, color) + body(key, 0, 0, flowE);
      // Symbols that rise above the pipe are moved down a little to stay centred
      if (['ball_valve', 'regulator', 'meter', 'clamp'].includes(key)) s = `<g transform="translate(0 4)">${s}</g>`;
    }
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-16 -15 32 30" width="${size}" height="${size}" aria-hidden="true" focusable="false">${s}</svg>`;
  }

  global.IsoSymbols = {
    AXES,
    INK,
    STROKE,
    CATALOG,
    FIELD_SYMBOL,
    screenDir,
    plane,
    place,
    forField,
    body,
    corner,
    legJoint,
    icon,
    socketBody: (x, y, p) => place(BODIES.socket(), x, y, p),
  };
})(window);
