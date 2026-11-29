// Utilidades comunes de las paginas.
document.addEventListener('DOMContentLoaded', () => {
  // Tipo de vehiculo -> placas: <select data-tipo-vehiculo="#id-select-placa">
  // Las opciones de placa llevan data-tipo; al cambiar el tipo solo se muestran las de ese tipo.
  document.querySelectorAll('select[data-tipo-vehiculo]').forEach(tipo => {
    const placa = document.querySelector(tipo.dataset.tipoVehiculo);
    if (!placa) return;
    const filtrar = () => {
      const t = tipo.value;
      placa.querySelectorAll('option[data-tipo]').forEach(o => {
        const visible = !t || o.dataset.tipo === t;
        o.hidden = !visible;
        o.disabled = !visible;
      });
      const sel = placa.selectedOptions[0];
      if (sel && sel.disabled) placa.value = '';
    };
    tipo.addEventListener('change', filtrar);
    // Al elegir una placa se ajusta el tipo
    placa.addEventListener('change', () => {
      const o = placa.selectedOptions[0];
      if (o && o.dataset.tipo && tipo.value !== o.dataset.tipo) {
        tipo.value = o.dataset.tipo;
        filtrar();
      }
    });
    filtrar();
  });

  // Casillas marcadas resaltadas (lista de trabajos mecanicos)
  document.querySelectorAll('.casillas input[type=checkbox]').forEach(c => {
    const marcar = () => c.closest('label').classList.toggle('marcada', c.checked);
    c.addEventListener('change', marcar);
    marcar();
  });

  // Filtro de texto sobre una lista: <input data-filtrar="#lista"> filtra los hijos por su texto
  document.querySelectorAll('input[data-filtrar]').forEach(inp => {
    const lista = document.querySelector(inp.dataset.filtrar);
    if (!lista) return;
    inp.addEventListener('input', () => {
      const t = inp.value.trim().toLowerCase();
      lista.querySelectorAll('[data-buscar]').forEach(el => {
        el.hidden = t !== '' && !el.dataset.buscar.toLowerCase().includes(t);
      });
    });
  });

  // Confirmacion antes de enviar: <form data-confirmar="¿Seguro?">
  document.querySelectorAll('form[data-confirmar]').forEach(f => {
    f.addEventListener('submit', e => {
      if (!confirm(f.dataset.confirmar)) e.preventDefault();
    });
  });
});
