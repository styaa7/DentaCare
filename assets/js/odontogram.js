(function () {
  const container = document.getElementById('odontogramContainer');
  const hiddenInput = document.getElementById('odontogramJsonInput');
  if (!container || !hiddenInput) return;

  const states = ['sehat', 'karies', 'tambal', 'cabut', 'hilang'];
  const stateLabels = {
    sehat: 'Sehat',
    karies: 'Karies',
    tambal: 'Tambal',
    cabut: 'Cabut',
    hilang: 'Hilang',
  };

  const upperLeft  = ['18', '17', '16', '15', '14', '13', '12', '11'];
  const upperRight = ['21', '22', '23', '24', '25', '26', '27', '28'];
  const lowerLeft  = ['48', '47', '46', '45', '44', '43', '42', '41'];
  const lowerRight = ['31', '32', '33', '34', '35', '36', '37', '38'];

  let odontogramState = {};
  try {
    const parsed = JSON.parse(hiddenInput.value || '{}');
    if (parsed && typeof parsed === 'object') {
      odontogramState = parsed;
    }
  } catch (e) {
    odontogramState = {};
  }

  [...upperLeft, ...upperRight, ...lowerLeft, ...lowerRight].forEach((code) => {
    if (!states.includes(odontogramState[code])) {
      odontogramState[code] = 'sehat';
    }
  });

  let activeTool = 'cycle';
  const toolButtons = document.querySelectorAll('[data-odon-tool]');
  toolButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeTool = btn.dataset.odonTool;
      toolButtons.forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
    });
  });

  function syncHidden() {
    hiddenInput.value = JSON.stringify(odontogramState);
  }

  function createToothButton(code) {
    const btn = document.createElement('button');
    btn.type = 'button';
    const current = odontogramState[code] || 'sehat';
    btn.className = `tooth-btn tooth-${current}`;
    btn.dataset.tooth = code;
    btn.title = `Gigi ${code}: ${stateLabels[current]}`;
    btn.innerHTML = `<span class="tooth-code">${code}</span><span class="tooth-state">${current}</span>`;

    btn.addEventListener('click', () => {
      let nextState;
      if (activeTool === 'cycle') {
        const idx = states.indexOf(odontogramState[code] || 'sehat');
        nextState = states[(idx + 1) % states.length];
      } else {
        nextState = activeTool;
      }
      odontogramState[code] = nextState;
      btn.className = `tooth-btn tooth-${nextState}`;
      btn.title = `Gigi ${code}: ${stateLabels[nextState]}`;
      btn.querySelector('.tooth-state').textContent = nextState;
      syncHidden();
    });

    return btn;
  }

  function renderJawRow(leftCodes, rightCodes, label) {
    const rowLabel = document.createElement('div');
    rowLabel.className = 'text-center text-muted small fw-semibold my-1';
    rowLabel.textContent = label;
    container.appendChild(rowLabel);

    const row = document.createElement('div');
    row.className = 'odontogram-row mb-2';
    leftCodes.forEach((c) => row.appendChild(createToothButton(c)));

    const divider = document.createElement('div');
    divider.className = 'odontogram-divider';
    row.appendChild(divider);

    rightCodes.forEach((c) => row.appendChild(createToothButton(c)));
    container.appendChild(row);
  }

  container.innerHTML = '';
  renderJawRow(upperLeft, upperRight, 'Rahang Atas (18–11 | 21–28)');
  renderJawRow(lowerLeft, lowerRight, 'Rahang Bawah (48–41 | 31–38)');
  syncHidden();
})();
