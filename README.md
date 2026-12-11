# 🎄 El Impostor en SerraInnova

![Estado](https://img.shields.io/badge/Estado-Completado-brightgreen)
![Tecnología](https://img.shields.io/badge/Stack-HTML5%20%7C%20CSS3%20%7C%20JS%20%7C%20PHP%208-blue)
![Despliegue](https://img.shields.io/badge/Deploy-Docker%20%2F%20Render-orange)
![Enfoque](https://img.shields.io/badge/Diseño-Mobile--First-red)

Aplicación web multijugador en tiempo real (**Mobile-First**) con temática navideña, desarrollada por el alumnado de **2.º de DAW** para el evento organizado por el alumnado de **ADE** en el **IES Serra Perenxisa**.

---

## 🎮 ¿En qué consiste el juego?

El juego permite que decenas de asistentes entren simultáneamente a una misma partida escaneando un **único código QR** desde sus teléfonos móviles, sin necesidad de instalar aplicaciones ni registrarse con contraseña.

### Flujo de la partida
1. **Acceso por QR y Lobby:** Cada jugador escanea el QR, introduce su nombre y pulsa **"Estoy Listo"**. Cuando todos los conectados (mínimo 3 jugadores) están listos, la partida comienza automáticamente a la vez en todos los dispositivos.
2. **Reparto secreto:**
   * **Jugadores inocentes:** Reciben una palabra secreta extraída de un glosario de 20 términos relacionados con *Informática, Administración, Educación e Inmobiliaria*.
   * **El Impostor:** Recibe una alerta indicando su rol junto con una **pista general** (el ámbito temático de la palabra), pero desconoce la palabra exacta.
3. **Rondas de pistas:** Los jugadores hablan en persona dando una palabra o pista por turnos sin desvelar el término secreto. Pueden hacer tantas rondas como quieran.
4. **Votación única (Muerte súbita):** Debajo de la palabra hay un botón **"Hora de votar"** con un contador en vivo. Cuando todos lo pulsan, se abre la pantalla de votación única:
   * Si la mayoría vota a un **inocente** (o hay empate), el impostor gana directamente.
   * Si la mayoría descubre al **impostor**, este dispone de una **última oportunidad** para escribir la palabra secreta (con validación inteligente que ignora tildes y mayúsculas) y robar la victoria.
5. **Reinicio automático:** Al finalizar, cada móvil muestra su cartel personalizado de **¡VICTORIA!** o **¡DERROTA!**. Cuando todos pulsan **"Continuar"**, se sortea un nuevo impostor y una nueva palabra automáticamente.

---

## 🛠️ Arquitectura y Tecnologías

El proyecto evita dependencias pesadas o bases de datos externas para garantizar velocidad y portabilidad:

* **Frontend:** HTML5 semántico (arquitectura SPA de 6 vistas), CSS3 responsive diseñado exclusivamente para pantallas móviles y JavaScript Vanilla (`Fetch API` + sincronización mediante *Polling* cada 1,5 segundos y persistencia de sesión con `sessionStorage`).
* **Backend:** PHP 8 nativo con endpoints REST que devuelven JSON filtrado (anti-trampas, ocultando la palabra al impostor desde el servidor).
* **Persistencia y Concurrencia:** Almacenamiento en archivo plano (`data/partida.json`) protegido mediante bloqueo exclusivo de archivos (`flock` con `LOCK_EX` / `LOCK_SH`) para evitar corrupción de datos cuando múltiples móviles pulsan botones en el mismo instante, además de gestión de inactividad.
* **Contenedores:** Configuración mediante `Dockerfile` lista para despliegue en **Render** o cualquier servidor compatible.

---

## 📂 Estructura del Proyecto

```text
impostor-serra/
├── api/                     # Endpoints del backend en PHP
│   ├── adivinar.php         # Comprueba la palabra en la última oportunidad del impostor
│   ├── continuar.php        # Gestiona el paso sincronizado a la siguiente ronda
│   ├── estado.php           # Sincronización (Polling) y filtrado de datos por rol
│   ├── gestor_json.php      # Motor de lectura/escritura segura con bloqueo flock
│   ├── listo.php            # Control de sala de espera e inicio automático
│   ├── reset.php            # Reinicio de emergencia de la sala
│   ├── unirse.php           # Registro de jugadores en la partida
│   ├── votar.php            # Recuento de votos y resolución de la partida
│   └── votar_inicio.php     # Contador para activar la fase de votación
├── css/
│   └── estilos.css          # Estilos navideños Mobile-First, tarjetas y banners
├── data/
│   ├── palabras.json        # Glosario de 20 palabras y sus pistas temáticas
│   └── partida.json         # Estado vivo de la sala (autogenerado)
├── js/
│   └── app.js               # Lógica del cliente, eventos y renderizado dinámico
├── Dockerfile               # Configuración de imagen para despliegue en Render
├── index.html               # Estructura principal de vistas
└── README.md                # Documentación del proyecto
