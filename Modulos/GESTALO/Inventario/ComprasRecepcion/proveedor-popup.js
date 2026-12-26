
            (() => {
                const enlace = document.getElementById('crear-proveedor');
                const dialogo = document.getElementById('dialogo-proveedor');
                const marco = document.getElementById('formulario-proveedor');
                const selector = document.getElementById('idProveedor');
                const estado = document.getElementById('estado-proveedor');
                enlace.addEventListener('click', evento => {
                    if (typeof dialogo.showModal !== 'function' || typeof window.crypto?.getRandomValues !== 'function') {
                        estado.textContent = 'Se abrirá otra pestaña. Para actualizar los proveedores tendrás que recargar la compra; guarda antes sus datos.';
                        return;
                    }
                    evento.preventDefault();
                    const destino = new URL(enlace.href, window.location.href);
                    destino.searchParams.set('popup', 'compras');
                    const flujo = Array.from(window.crypto.getRandomValues(new Uint8Array(16)),
                        byte => byte.toString(16).padStart(2, '0')).join('');
                    destino.searchParams.set('flujo', flujo);
                    marco.src = destino.href;
                    dialogo.showModal();
                });
                document.getElementById('cerrar-dialogo-proveedor').addEventListener('click', () => dialogo.close());
                dialogo.addEventListener('close', () => marco.removeAttribute('src'));
                window.addEventListener('message', evento => {
                    if (evento.origin !== window.location.origin || evento.source !== marco.contentWindow
                        || !evento.data || String(evento.data.empresa) !== dialogo.dataset.empresa) return;
                    if (evento.data.tipo === 'gestalo-proveedor-cancelar') {
                        dialogo.close();
                        return;
                    }
                    if (evento.data.tipo !== 'gestalo-proveedor-creado'
                        || !Number.isSafeInteger(evento.data.id) || evento.data.id < 1
                        || typeof evento.data.nombre !== 'string' || !evento.data.nombre.trim()) return;
                    const valor = String(evento.data.id);
                    let opcion = Array.from(selector.options).find(item => item.value === valor);
                    if (!opcion) {
                        opcion = document.createElement('option');
                        opcion.value = valor;
                        selector.appendChild(opcion);
                    }
                    opcion.textContent = evento.data.nombre;
                    selector.value = valor;
                    estado.textContent = 'Proveedor creado y seleccionado. Los datos de la compra se conservan.';
                    dialogo.close();
                });
            })();
            