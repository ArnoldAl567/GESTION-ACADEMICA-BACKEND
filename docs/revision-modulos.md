# Revisión de módulos — 28 de octubre de 2026

La revisión contrasta los 16 módulos solicitados con pantallas Angular, rutas Laravel, persistencia y pruebas de integración en PostgreSQL. La institución conserva sus reglas: alumnas de primaria y una docente titular para todos los cursos de una sola aula.

| Módulo solicitado | Pantalla | Persistencia y funcionamiento revisado |
| --- | --- | --- |
| Usuarios, roles y permisos | Usuarios y roles | Cuentas, roles activos, permisos por acción y restricciones por perfil. |
| Años y periodos | Años y periodos | Fechas, periodos y activación exclusiva de año y periodo. |
| Grados y secciones | Grados y secciones | Aulas de primaria, capacidad y cursos vinculados. |
| Cursos y competencias | Cursos y competencias | Asignaturas, competencias, capacidades, desempeños y criterios. |
| Asignación docente | Asignación docente | Titular por aula, cursos y periodos; una sola aula por docente. |
| Asistencia | Asistencia | Presente, falta, tardanza y justificación por fecha y matrícula. |
| Calendario académico y eventos | Calendario y eventos | Fechas, tipos de evento, ámbito institucional o de aula y estado. |
| Planificación, tareas y actividades | **Planificación y tareas (añadido)** | Planificaciones, tareas, actividades y materiales con curso, aula, periodo, fecha, entrega y estado. |
| Estudiantes | Alumnas | Datos personales, apoderado, documentos registrados e historial de matrículas. Incluye alumnas sin matrícula. |
| Padres y apoderados | Apoderados | Datos de contacto, cuenta de acceso y alumnas vinculadas. |
| Docentes y personal administrativo | Docentes / Personal administrativo | Registros y cuentas del personal, cargos y estado. |
| Matrículas | Matrículas | Año, grado, sección, capacidad, duplicados y activación. |
| Horarios | Horarios | Bloques semanales por aula y curso, titular y validación de cruces. |
| Evaluaciones y calificaciones | Evaluaciones / Notas por periodo | Evaluaciones, competencias, notas, ponderación y bloqueo al cerrar el periodo. |
| Libreta y seguimiento académico | Libreta y seguimiento | Promedios, niveles de logro, asistencia, conclusiones, conducta y PDF. |
| Conducta, incidencias y seguimiento | **Conducta e incidencias (completado)** | Observaciones, faltas, incidencias, reconocimientos, acciones tomadas, próxima fecha y estado del seguimiento. |

## Cambios de esta revisión

- Tabla `learning_activities` para planificación, tareas, actividades y materiales.
- Campos `action_taken`, `follow_up_on` y `status` en `student_observations`; se conserva el historial existente.
- API `management/learning-activities` y `management/conduct-records`, con listado, creación, edición y eliminación según permisos.
- Ambos módulos admiten filtros de aula y periodo y búsqueda. Los formularios avisan antes de descartar cambios.
- Las docentes solo acceden a sus aulas; los apoderados no reciben acceso a estos registros internos. Los periodos cerrados quedan en modo consulta.

## Verificación reproducible

- `php artisan test`: pruebas existentes de módulos, permisos, evaluaciones, libreta y pruebas nuevas en `PlanificacionConductaTest`.
- `npx ng build --configuration development`: compilación de las pantallas y rutas.
- `npx ng test --watch=false --browsers=ChromeHeadless`: pruebas Angular.

Los documentos de alumnas y los materiales docentes se registran mediante sus datos y texto descriptivo. Esta revisión no incorpora un repositorio de archivos adjuntos ni entrega de tareas por las familias.
