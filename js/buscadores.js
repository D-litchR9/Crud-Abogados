/* BUSCADORES DEL PANEL ADMIN
   se filtra la tabla de expedientes mientras se escribe este cambio se hace en el panel.php.
   - en editar_abogado.php y editar_cliente.php se filtra la lista desplegable por nombre de cada persona. */

   (function () {
    // Quita tildes y pasa a minusculas: "Auditoria" encuentra "Auditoría"
    const normalizar = t => (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

    /* ---------- Tabla de expedientes  ---------- */
    const buscador = document.getElementById('buscarExpediente');
    const tabla = document.querySelector('.data-table');

    if (buscador && tabla) {
        const cuerpo = tabla.querySelector('tbody');
        const filas = Array.from(cuerpo.querySelectorAll('tr'));
        const columnas = tabla.querySelectorAll('thead th').length;
        const contador = document.getElementById('contadorExpedientes');
        const pie = document.querySelector('.panel-footer p');

        // Fila que se muestra cuando no hay coincidencias
        const vacia = document.createElement('tr');
        vacia.style.display = 'none';
        vacia.innerHTML = '<td colspan="' + columnas + '" class="empty-state">No se encontraron expedientes con esa búsqueda.</td>';
        cuerpo.appendChild(vacia);

        buscador.addEventListener('input', function () {
            const q = normalizar(buscador.value.trim());
            let visibles = 0;

            filas.forEach(function (tr) {
                const coincide = normalizar(tr.textContent).includes(q);
                tr.style.display = coincide ? '' : 'none';
                if (coincide) visibles++;
            });

            vacia.style.display = (visibles === 0 && filas.length > 0) ? '' : 'none';
            if (contador) contador.textContent = visibles + ' expedientes';
            if (pie) pie.textContent = 'Mostrando ' + visibles + ' expedientes';
        });

        // Enter no debe recargar nada
        buscador.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }

    /* ---------- Busqueda de abogados / clientes en editar_abogado.php, editar_cliente.php ----------
       Al escribir se muestra debajo una lista con las personas que coinciden*/
      
    const filtro = document.getElementById('filtroLista');
    const lista = document.querySelector('select[name="id"]');

    if (filtro && lista) {
        // Personas disponibles, tomadas de la lista desplegable (se omite "-- Seleccionar --")
        const personas = Array.from(lista.options).slice(1).map(function (op) {
            return { id: op.value, texto: op.text.trim().replace(/\s+/g, ' '), norm: normalizar(op.text) };
        });

        const caja = document.createElement('div');
        caja.className = 'lista-resultados';
        caja.hidden = true;
        const contenedor = filtro.closest('.input-with-icon') || filtro.parentNode;
        contenedor.insertAdjacentElement('afterend', caja);

        let coincidencias = [];
        let activo = -1;

        function elegir(persona) {
            lista.value = persona.id;
            lista.form.submit();
        }

        function marcarActivo() {
            Array.from(caja.querySelectorAll('.item-resultado')).forEach(function (el, i) {
                el.classList.toggle('activo', i === activo);
                if (i === activo && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
            });
        }

        function pintar() {
            const q = normalizar(filtro.value.trim());
            caja.textContent = '';
            activo = -1;

            if (q === '') { caja.hidden = true; coincidencias = []; return; }

            coincidencias = personas.filter(function (p) { return p.norm.includes(q); }).slice(0, 8);
            caja.hidden = false;

            if (coincidencias.length === 0) {
                const vacio = document.createElement('div');
                vacio.className = 'resultado-vacio';
                vacio.textContent = 'No se encontraron coincidencias.';
                caja.appendChild(vacio);
                return;
            }

            coincidencias.forEach(function (p) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'item-resultado';
                const icono = document.createElement('i');
                icono.className = 'fa-regular fa-user';
                btn.appendChild(icono);
                btn.appendChild(document.createTextNode(p.texto));
                btn.addEventListener('click', function () { elegir(p); });
                caja.appendChild(btn);
            });
        }

        filtro.addEventListener('input', pintar);

        filtro.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' && coincidencias.length) {
                e.preventDefault();
                activo = (activo + 1) % coincidencias.length;
                marcarActivo();
            } else if (e.key === 'ArrowUp' && coincidencias.length) {
                e.preventDefault();
                activo = activo <= 0 ? coincidencias.length - 1 : activo - 1;
                marcarActivo();
            } else if (e.key === 'Enter') {
                e.preventDefault(); // Enter no envia el formulario: elige la opcion resaltada (o la primera)
                if (coincidencias.length) elegir(coincidencias[activo >= 0 ? activo : 0]);
            } else if (e.key === 'Escape') {
                filtro.value = '';
                pintar();
            }
        });
    }
})();