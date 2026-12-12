const seed = (x, y) => ((x * 29 + y * 17 + x * y * 7) % 31) / 31;

export const stations = {
  ceo: { x: 18.3, y: 33.6, skin: '#f0b37b', hair: '#30263d', shirt: '#a592f0' },
  orion: { x: 47.6, y: 34.3, skin: '#e5a678', hair: '#684536', shirt: '#7889ee' },
  leo: { x: 77.0, y: 33.9, skin: '#bb805b', hair: '#21283c', shirt: '#69b898' },
  benjamin: { x: 77.0, y: 76.3, skin: '#e3b18d', hair: '#483b4b', shirt: '#67a3e6' },
  eva: { x: 25.9, y: 30, skin: '#d59b75', hair: '#593c3c', shirt: '#cd796e' },
  ux: { x: 39, y: 31, skin: '#bc8a65', hair: '#32263e', shirt: '#e192bd' },
  ui: { x: 55.8, y: 31, skin: '#e2a577', hair: '#664236', shirt: '#7e95e7' },
  webdev: { x: 86.9, y: 33.6, skin: '#ddb08b', hair: '#5e4169', shirt: '#b28be7' },
  appdev: { x: 68.5, y: 30, skin: '#a46f58', hair: '#2c2d3f', shirt: '#6ec3ad' },
  'athlete-qa': { x: 14.5, y: 74.4, skin: '#da9c78', hair: '#342738', shirt: '#72bace' },
  'trainer-qa': { x: 23.3, y: 78, skin: '#e9b083', hair: '#614330', shirt: '#e29670' },
  'sponsor-qa': { x: 47.7, y: 77.2, skin: '#c88d68', hair: '#302435', shirt: '#d7aa62' }
};

export function drawAvatar(canvas, person, full = false, color) {
  const c = canvas.getContext('2d');
  const r = (x, y, w, h, color) => { c.fillStyle = color; c.fillRect(x, y, w, h); };
  const { skin, hair, shirt } = stations[person] ?? { skin: '#d3a184', hair: '#393046', shirt: color ?? '#a69ffa' };
  if (!full) c.clearRect(0, 0, canvas.width, canvas.height);
  if (full) {
    r(3, 21, 12, 3, '#11122364');
    r(5, 17, 3, 5, '#272239');
    r(10, 17, 3, 5, '#272239');
    r(4, 21, 4, 2, '#14172a');
    r(10, 21, 4, 2, '#14172a');
  }
  r(4, 13, 10, 7, '#221c37');
  r(5, 13, 8, 6, shirt);
  r(3, 14, 2, 4, shirt);
  r(13, 14, 2, 4, shirt);
  r(3, 18, 2, 2, skin);
  r(13, 18, 2, 2, skin);
  r(8, 13, 2, 4, '#ffffff49');
  r(4, 3, 10, 9, hair);
  r(6, 2, 6, 2, hair);
  r(5, 6, 8, 6, skin);
  r(6, 12, 6, 1, skin);
  r(6, 4, 6, 2, hair);
  r(5, 6, 2, 2, hair);
  r(7, 8, 1, 2, '#2a2131');
  r(11, 8, 1, 2, '#2a2131');
  r(8, 11, 3, 1, '#a35f59');
}

export function drawOffice(canvas) {
  const c = canvas.getContext('2d');
  const r = (x, y, w, h, color) => { c.fillStyle = color; c.fillRect(x, y, w, h); };
  const tiled = (x, y, w, h, colors, wood = false) => {
    r(x, y, w, h, colors[0]);
    const tw = wood ? 16 : 8;
    const th = wood ? 5 : 8;
    for (let dy = 0; dy < h; dy += th) {
      for (let dx = 0; dx < w; dx += tw) {
        const n = Math.floor(seed(x + dx, y + dy) * colors.length);
        r(x + dx, y + dy, Math.min(tw - 1, w - dx), Math.min(th - 1, h - dy), colors[n]);
        if (wood && seed(dx + 8, dy + 3) > .42) r(x + dx + 2, y + dy + 1, Math.min(7, w - dx - 2), 1, '#ffffff13');
      }
    }
  };
  const wall = (x, y, w, color = '#6f648e') => {
    r(x, y + 2, w, 9, '#19162f');
    r(x, y, w, 6, color);
    r(x, y, w, 1, '#b8a7d588');
    r(x, y + 5, w, 2, '#39314f');
  };
  const room = (x, y, w, h, palette, wood, door) => {
    r(x + 2, y + 4, w, h, '#100f2596');
    tiled(x + 3, y + 7, w - 6, h - 9, palette, wood);
    wall(x, y, w);
    r(x, y + 6, 3, h - 6, '#514665');
    r(x + w - 3, y + 6, 3, h - 6, '#4a3e63');
    r(x + 3, y + 9, w - 6, 2, '#16122f33');
    r(x, y + h - 2, w, 3, '#342d49');
    r(x + door, y + h - 3, 20, 4, '#8a7f9d');
    r(x + door + 3, y + h - 2, 14, 2, '#9488ac');
  };
  const window = (x, y, w) => {
    r(x, y, w, 8, '#221f3e');
    r(x + 1, y + 1, w - 2, 5, '#8bb0ce');
    r(x + 2, y + 1, w - 4, 1, '#c2d7ee');
    r(x + (w >> 1), y + 1, 1, 5, '#56577f');
    r(x + 2, y + 5, w - 4, 1, '#526485');
  };
  const plant = (x, y) => {
    r(x + 1, y + 8, 9, 3, '#251e3944');
    r(x + 3, y + 6, 5, 5, '#bc836c');
    r(x + 2, y + 6, 7, 2, '#e1a58d');
    r(x, y + 3, 4, 3, '#3c7c64');
    r(x + 2, y + 1, 4, 4, '#579476');
    r(x + 5, y, 3, 6, '#72b18c');
    r(x + 7, y + 3, 3, 2, '#43795c');
    r(x + 3, y + 4, 4, 2, '#386d59');
  };
  const desk = (x, y, color, screens = 1) => {
    r(x + 1, y + 5, 33, 13, '#17142b42');
    r(x + 2, y + 11, 3, 6, '#342d49');
    r(x + 26, y + 11, 3, 6, '#342d49');
    r(x, y + 2, 31, 11, '#b98b72');
    r(x, y + 2, 31, 2, '#f2c6a5');
    r(x, y + 11, 31, 2, '#78584d');
    for (let i = 0; i < screens; i++) {
      const m = x + (screens === 1 ? 9 : 4 + i * 12);
      r(m, y - 3, 11, 8, '#242540');
      r(m + 1, y - 2, 9, 5, '#313754');
      r(m + 2, y - 1, 7, 1, color);
      r(m + 3, y + 1, 4, 1, color);
      r(m + 5, y + 4, 2, 2, '#403854');
    }
    r(x + 9, y + 8, 10, 2, '#f0e2d5');
    r(x + 22, y + 8, 2, 2, '#ffe4c9');
    r(x + 12, y + 16, 8, 6, '#30314a');
    r(x + 11, y + 16, 10, 2, '#786786');
  };
  const rug = (x, y, w, h, bg, line) => {
    r(x + 1, y + 2, w, h, '#15162b45');
    r(x, y, w, h, bg);
    r(x + 2, y + 2, w - 4, 1, line);
    r(x + 2, y + h - 3, w - 4, 1, line);
    r(x + 2, y + 3, 1, h - 6, line);
    r(x + w - 3, y + 3, 1, h - 6, line);
  };
  const cabinet = (x, y, w) => {
    r(x, y, w, 12, '#58415d');
    r(x + 1, y, w - 2, 2, '#ad8395');
    r(x + 2, y + 4, w - 4, 4, '#87677a');
    r(x + w / 2 - 1, y + 6, 3, 1, '#e0b492');
    r(x, y + 11, w, 2, '#392c47');
  };
  const sofa = (x, y, w, color, bright) => {
    r(x + 1, y + 2, w, 12, '#17142b44');
    r(x, y, w, 12, color);
    r(x + 2, y + 1, w - 4, 3, bright);
    r(x + 3, y + 6, w - 6, 4, bright);
    r(x + w / 2, y + 6, 1, 4, color);
  };

  r(0, 0, 384, 220, '#211b37');
  for (let y = 4; y < 220; y += 6) for (let x = 4; x < 384; x += 6) {
    r(x, y, 1, 1, seed(x, y) > .85 ? '#66537e' : '#382c51');
  }
  r(24, 21, 339, 183, '#130f2582');
  tiled(21, 17, 342, 182, ['#55476d', '#5a4c73', '#51466b', '#574974']);
  const wood = ['#9f7870', '#a68075', '#ac8478', '#98736f', '#a17a76'];
  const cool = ['#527a78', '#557f7d', '#4e7476', '#587f84'];
  const blue = ['#52647e', '#50607b', '#596984', '#4a5d77'];
  const warm = ['#846e81', '#897187', '#7b657c', '#8e758a'];
  const dusk = ['#5d5877', '#655c7b', '#615778', '#5a5372'];
  room(20, 16, 103, 76, wood, true, 69);
  room(126, 16, 113, 76, dusk, false, 48);
  room(242, 16, 122, 76, cool, false, 20);
  room(20, 112, 103, 81, wood, true, 64);
  room(126, 112, 113, 81, warm, false, 50);
  room(242, 112, 122, 81, blue, false, 20);
  r(20, 113, 103, 3, '#9989ad');
  r(126, 113, 113, 3, '#9989ad');
  r(242, 113, 122, 3, '#9989ad');
  for (const x of [30, 78, 140, 197, 250, 304, 332]) window(x, 15, 19);
  for (const x of [31, 144, 200, 257, 326]) window(x, 113, 17);
  r(26, 101, 333, 2, '#b1a1c440');
  r(26, 105, 333, 1, '#a795bc37');
  for (const x of [29, 128, 237, 354]) {
    r(x, 97, 3, 2, '#a696be');
    r(x, 108, 3, 2, '#a696be');
  }
  rug(48, 47, 42, 34, '#74608c', '#c4a4b5');
  desk(55, 45, '#be9bf6');
  cabinet(99, 34, 15); plant(29, 68); plant(101, 69); plant(31, 32);
  rug(159, 43, 48, 40, '#76678d', '#ad98b3');
  desk(167, 47, '#9eb3fa');
  cabinet(218, 34, 12); plant(135, 67); plant(219, 69);
  r(142, 31, 58, 9, '#342b4c'); r(144, 32, 54, 6, '#baacc3');
  r(148, 34, 18, 1, '#70647c'); r(171, 36, 21, 1, '#8d73a0');
  rug(278, 42, 41, 40, '#688988', '#8eb8ad');
  desk(281, 46, '#8bdbb7', 2); desk(325, 45, '#9ce3ce', 2);
  r(249, 30, 13, 29, '#343853');
  for (let y = 34; y < 53; y += 5) { r(251, y, 9, 3, '#626c88'); r(257, y + 1, 2, 1, '#a6e6b9'); }
  plant(343, 68); plant(250, 71);
  rug(36, 143, 64, 34, '#837090', '#bd9ba8');
  sofa(42, 136, 35, '#446870', '#6a9691');
  sofa(38, 174, 29, '#4b6d74', '#73a2a3');
  r(58, 151, 26, 13, '#674e5d'); r(59, 150, 25, 10, '#cf9c78');
  r(62, 151, 9, 6, '#e7c9a8'); r(77, 152, 4, 4, '#ece4bf');
  cabinet(94, 130, 19); plant(28, 173); plant(103, 175); plant(28, 133);
  rug(146, 136, 73, 43, '#a0879a', '#c5a6b0');
  r(161, 147, 45, 22, '#634d64'); r(160, 145, 46, 18, '#b8887d');
  r(162, 146, 42, 13, '#d6a592'); r(170, 149, 23, 8, '#dcb6a6');
  r(179, 150, 6, 4, '#f4decb'); r(191, 153, 4, 3, '#a26c82');
  for (const x of [163, 178, 193]) {
    sofa(x, 135, 10, '#574865', '#786183');
    sofa(x, 164, 10, '#574865', '#786183');
  }
  plant(135, 172); plant(222, 174); cabinet(217, 128, 13);
  rug(277, 139, 43, 39, '#637492', '#8ca4bc');
  desk(281, 141, '#89cafa', 2); desk(326, 144, '#b5cafa');
  r(249, 130, 13, 30, '#2a344b');
  for (let y = 134; y < 155; y += 6) { r(251, y, 9, 4, '#586982'); r(258, y + 1, 1, 2, '#99dcbd'); }
  plant(344, 173); plant(251, 174);
  r(16, 201, 352, 1, '#413258');
  r(16, 204, 352, 1, '#322642');
}
