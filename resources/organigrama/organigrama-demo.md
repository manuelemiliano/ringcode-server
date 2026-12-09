# Organigrama v0.1 (borrador)

Exportado el 2026-12-08 16:00. Puedes editar el bloque `mermaid` y volverlo a subir en **Organigrama → Importación** para aplicar correcciones en borrador.

```mermaid
flowchart TD
    %% ROLES DEL SISTEMA
    %% ROL: Super Admin | Acceso total al sistema
    %% ROL: Asesor Staff | Personal de asesoría jurídica, comunicación y auditoría
    %% ROL: Dirección Ejecutiva | Titulares de dirección general y direcciones de área
    %% ROL: Mandos Medios | Subdirectores, coordinadores y jefes de departamento
    %% ROL: Personal Adscrito | Usuarios adscritos a un área sin cargo específico
    %% ROL: Operativo | Analistas y especialistas con cargo asignado

    %% PUESTOS Y CARGOS
    %% PUESTO: DIR-GRAL | Director(a) General | N1 | Máxima autoridad ejecutiva
    %% PUESTO: ASESOR | Asesor(a) Especializado(a) | N2 | Asesoría técnica o jurídica de tipo staff
    %% PUESTO: DIR-AREA | Director(a) de Área | N2 | Responsable de dirección de área
    %% PUESTO: SUBDIR | Subdirector(a) | N3 | Responsable de subdirección
    %% PUESTO: JEFE-DEPTO | Jefe(a) de Departamento | N3 | Responsable de departamento
    %% PUESTO: JEFE-UNID | Titular de Unidad | N4 | Responsable de unidad especializada
    %% PUESTO: COORD | Coordinador(a) | N3 | Responsable de coordinación operativa
    %% PUESTO: SIN-CARGO | Personal Adscrito (Sin Cargo) | N6 | Usuario dependiente de un área sin cargo específico
    %% PUESTO: ANALISTA-SR | Analista Senior | N5 | Especialista técnico senior
    %% PUESTO: ANALISTA-JR | Analista Junior | N6 | Personal técnico operativo

    %% DEPENDENCIAS Y ÁREAS
    subgraph DEP_DEP_CORP["DEP-CORP | CORP | Corporativo Central"]
        A_1["DG-01 | DG | Dirección General | N1 | TU_DIRECCION_GENERAL"]
        A_2["AJ-01 | AJ | Asesoría Jurídica | N2 | TU_ASESORIA_STAFF"]
        A_3["AUD-01 | AUD | Auditoría Interna | N2 | TU_ASESORIA_STAFF"]
        A_4["DIR-ADM | DA | Dirección de Administración y Finanzas | N2 | TU_DIRECCION"]
        A_5["SUB-RH | RH | Subdirección de Capital Humano | N3 | TU_SUBDIRECCION"]
        A_8["DEPTO-FIN | FIN | Departamento de Contabilidad y Tesorería | N3 | TU_DEPARTAMENTO"]
        A_9["DEPTO-SEG | SEG | Departamento de Seguridad Patrimonial | N3 | TU_DEPARTAMENTO"]
        A_6["DEPTO-NOM | NOM | Departamento de Nómina | N4 | TU_DEPARTAMENTO"]
        A_7["DEPTO-CAP | CAP | Departamento de Capacitación | N4 | TU_DEPARTAMENTO"]
        A_10["UNID-CTRL | CTRL | Unidad de Control de Gestión | N4 | TU_UNIDAD"]
    end

    subgraph DEP_DEP_OPS["DEP-OPS | OPS | Operaciones y Servicios"]
        A_11["DIR-OPS | DO | Dirección de Operaciones | N2 | TU_DIRECCION"]
        A_12["COM-01 | COM | Asesoría de Comunicación Operativa | N3 | TU_ASESORIA_STAFF"]
        A_13["SUB-LOG | LOG | Subdirección de Logística | N3 | TU_SUBDIRECCION"]
        A_16["DEPTO-EXP | EXP | Departamento de Expansión Regional | N3 | TU_DEPARTAMENTO"]
        A_18["COORD-SUS | SUS | Coordinación de Sustentabilidad | N3 | TU_COORDINACION"]
        A_14["COORD-DIST | DIST | Coordinación de Distribución | N4 | TU_COORDINACION"]
        A_15["DEPTO-ALM | ALM | Departamento de Almacenes | N4 | TU_DEPARTAMENTO"]
        A_17["UNID-CAL | CAL | Unidad de Aseguramiento de Calidad | N4 | TU_UNIDAD"]
    end

    subgraph DEP_DEP_INN["DEP-INN | INN | Innovación y Tecnología"]
        A_19["DIR-TI | DTI | Dirección de Tecnologías de la Información | N2 | TU_DIRECCION"]
        A_20["SUB-DEV | DEV | Subdirección de Desarrollo de Software | N3 | TU_SUBDIRECCION"]
        A_21["DEPTO-BACK | BACK | Departamento de Backend y APIs | N4 | TU_DEPARTAMENTO"]
        A_22["DEPTO-FRONT | FRONT | Departamento de Experiencia Digital | N4 | TU_DEPARTAMENTO"]
        A_23["UNID-SOP | SOP | Unidad de Soporte Técnico | N4 | TU_UNIDAD"]
        A_24["UNID-IA | IA | Unidad de Inteligencia Artificial | N4 | TU_UNIDAD"]
    end

    %% RELACIONES JERÁRQUICAS
    A_1 -.-> A_2
    A_1 -.-> A_3
    A_1 --> A_4
    A_1 --> A_11
    A_1 --> A_19
    A_4 --> A_5
    A_4 --> A_8
    A_1 --> A_9
    A_11 -.-> A_12
    A_11 --> A_13
    A_11 --> A_16
    A_11 --> A_18
    A_19 --> A_20
    A_5 --> A_6
    A_5 --> A_7
    A_1 --> A_10
    A_13 --> A_14
    A_13 --> A_15
    A_11 --> A_17
    A_20 --> A_21
    A_20 --> A_22
    A_19 --> A_23
    A_20 --> A_24

    %% USUARIOS
    %% USUARIO: u01.mendoza | Elena | Mendoza | Ríos | elena.mendoza@horizonte-demo.test | Super Admin
    %% USUARIO: u02.salazar | Ricardo | Salazar | Paredes | ricardo.salazar@horizonte-demo.test | Asesor Staff
    %% USUARIO: u03.navarro | Patricia | Navarro | Cruz | patricia.navarro@horizonte-demo.test | Dirección Ejecutiva
    %% USUARIO: u06.herrera | Fernando | Herrera | León | fernando.herrera@horizonte-demo.test | Mandos Medios
    %% USUARIO: u07.castillo | Gabriela | Castillo | Soto | gabriela.castillo@horizonte-demo.test | Mandos Medios
    %% USUARIO: u08.morales | Alejandro | Morales | Vargas | alejandro.morales@horizonte-demo.test | Mandos Medios
    %% USUARIO: u09.ortega | Valeria | Ortega | Núñez | valeria.ortega@horizonte-demo.test | Mandos Medios
    %% USUARIO: u10.silva | Diego | Silva | Romero | diego.silva@horizonte-demo.test | Mandos Medios
    %% USUARIO: u11.ramos | Mariana | Ramos | Aguilar | mariana.ramos@horizonte-demo.test | Mandos Medios
    %% USUARIO: u04.campos | Héctor | Campos | Medina | hector.campos@horizonte-demo.test | Dirección Ejecutiva
    %% USUARIO: u12.reyes | Andrés | Reyes | Ponce | andres.reyes@horizonte-demo.test | Asesor Staff
    %% USUARIO: u13.guerrero | Claudia | Guerrero | Lara | claudia.guerrero@horizonte-demo.test | Mandos Medios
    %% USUARIO: u14.mendez | Roberto | Méndez | Flores | roberto.mendez@horizonte-demo.test | Mandos Medios
    %% USUARIO: u15.cruz | Daniela | Cruz | Ibarra | daniela.cruz@horizonte-demo.test | Mandos Medios
    %% USUARIO: u16.ibarra | Javier | Ibarra | Chávez | javier.ibarra@horizonte-demo.test | Mandos Medios
    %% USUARIO: u05.delgado | Sofía | Delgado | Fuentes | sofia.delgado@horizonte-demo.test | Dirección Ejecutiva
    %% USUARIO: u17.luna | Paola | Luna | Serrano | paola.luna@horizonte-demo.test | Mandos Medios
    %% USUARIO: u18.juarez | Arturo | Juárez | Esquivel | arturo.juarez@horizonte-demo.test | Mandos Medios
    %% USUARIO: u19.vega | Mónica | Vega | Domínguez | monica.vega@horizonte-demo.test | Mandos Medios
    %% USUARIO: u20.romero | Eduardo | Romero | Guzmán | eduardo.romero@horizonte-demo.test | Mandos Medios
    %% USUARIO: u39.corona | Paulina | Corona | Valdés | paulina.corona@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u21.torres | Lucía | Torres | Bautista | lucia.torres@horizonte-demo.test | Operativo
    %% USUARIO: u40.valdes | Manuel | Valdés | Olvera | manuel.valdes@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u41.olvera | Jessica | Olvera | Robles | jessica.olvera@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u23.chavez | Adriana | Chávez | Cabrera | adriana.chavez@horizonte-demo.test | Operativo
    %% USUARIO: u22.flores | Sergio | Flores | Morales | sergio.flores@horizonte-demo.test | Operativo
    %% USUARIO: u24.gomez | Raúl | Gómez | Pacheco | raul.gomez@horizonte-demo.test | Operativo
    %% USUARIO: u42.robles | Jorge | Robles | Maldonado | jorge.robles@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u25.diaz | Beatriz | Díaz | Cortés | beatriz.diaz@horizonte-demo.test | Operativo
    %% USUARIO: u26.santos | Óscar | Santos | Molina | oscar.santos@horizonte-demo.test | Operativo
    %% USUARIO: u27.molina | Verónica | Molina | Mejía | veronica.molina@horizonte-demo.test | Operativo
    %% USUARIO: u43.maldonado | Tania | Maldonado | Tapia | tania.maldonado@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u28.mejia | Enrique | Mejía | Lozano | enrique.mejia@horizonte-demo.test | Operativo
    %% USUARIO: u44.tapia | Víctor | Tapia | Galindo | victor.tapia@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u45.galindo | Fabiola | Galindo | Montoya | fabiola.galindo@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u29.lozano | Natalia | Lozano | Peña | natalia.lozano@horizonte-demo.test | Operativo
    %% USUARIO: u30.pena | Gustavo | Peña | Castañeda | gustavo.pena@horizonte-demo.test | Operativo
    %% USUARIO: u31.rojas | Karla | Rojas | Carrillo | karla.rojas@horizonte-demo.test | Operativo
    %% USUARIO: u46.montoya | Hugo | Montoya | Becerra | hugo.montoya@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u47.becerra | Ximena | Becerra | Solís | ximena.becerra@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u32.carrillo | Iván | Carrillo | Sandoval | ivan.carrillo@horizonte-demo.test | Operativo
    %% USUARIO: u48.solis | Mauricio | Solís | Escobedo | mauricio.solis@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u33.sandoval | Lorena | Sandoval | Bravo | lorena.sandoval@horizonte-demo.test | Operativo
    %% USUARIO: u49.escobedo | Renata | Escobedo | Cisneros | renata.escobedo@horizonte-demo.test | Personal Adscrito
    %% USUARIO: u34.bravo | Miguel | Bravo | Trejo | miguel.bravo@horizonte-demo.test | Operativo
    %% USUARIO: u35.trejo | Andrea | Trejo | Miranda | andrea.trejo@horizonte-demo.test | Operativo
    %% USUARIO: u36.miranda | César | Miranda | Zamora | cesar.miranda@horizonte-demo.test | Operativo
    %% USUARIO: u37.zamora | Brenda | Zamora | Palacios | brenda.zamora@horizonte-demo.test | Operativo
    %% USUARIO: u38.palacios | Rodrigo | Palacios | Corona | rodrigo.palacios@horizonte-demo.test | Operativo
    %% USUARIO: u50.cisneros | Omar | Cisneros | Villanueva | omar.cisneros@horizonte-demo.test | Personal Adscrito

    %% ASIGNACIONES
    %% ASIGNACION: DG-01 | elena.mendoza@horizonte-demo.test | DIR-GRAL | titular | 2026-01-01
    %% ASIGNACION: AJ-01 | ricardo.salazar@horizonte-demo.test | ASESOR | titular | 2026-01-01
    %% ASIGNACION: DIR-ADM | patricia.navarro@horizonte-demo.test | DIR-AREA | titular | 2026-01-01
    %% ASIGNACION: SUB-RH | fernando.herrera@horizonte-demo.test | SUBDIR | titular | 2026-01-15
    %% ASIGNACION: DEPTO-NOM | gabriela.castillo@horizonte-demo.test | JEFE-DEPTO | titular | 2026-01-15
    %% ASIGNACION: DEPTO-CAP | alejandro.morales@horizonte-demo.test | JEFE-DEPTO | titular | 2026-01-15
    %% ASIGNACION: DEPTO-FIN | valeria.ortega@horizonte-demo.test | JEFE-DEPTO | titular | 2026-01-15
    %% ASIGNACION: DEPTO-SEG | diego.silva@horizonte-demo.test | JEFE-DEPTO | titular | 2026-02-01
    %% ASIGNACION: UNID-CTRL | mariana.ramos@horizonte-demo.test | JEFE-UNID | titular | 2026-02-01
    %% ASIGNACION: DIR-OPS | hector.campos@horizonte-demo.test | DIR-AREA | titular | 2026-01-01
    %% ASIGNACION: COM-01 | andres.reyes@horizonte-demo.test | ASESOR | titular | 2026-02-01
    %% ASIGNACION: SUB-LOG | claudia.guerrero@horizonte-demo.test | SUBDIR | titular | 2026-02-01
    %% ASIGNACION: COORD-DIST | roberto.mendez@horizonte-demo.test | COORD | titular | 2026-02-01
    %% ASIGNACION: DEPTO-ALM | daniela.cruz@horizonte-demo.test | JEFE-DEPTO | titular | 2026-02-01
    %% ASIGNACION: UNID-CAL | javier.ibarra@horizonte-demo.test | JEFE-UNID | titular | 2026-02-15
    %% ASIGNACION: DIR-TI | sofia.delgado@horizonte-demo.test | DIR-AREA | titular | 2026-01-01
    %% ASIGNACION: SUB-DEV | paola.luna@horizonte-demo.test | SUBDIR | titular | 2026-02-15
    %% ASIGNACION: DEPTO-BACK | arturo.juarez@horizonte-demo.test | JEFE-DEPTO | titular | 2026-02-15
    %% ASIGNACION: DEPTO-FRONT | monica.vega@horizonte-demo.test | JEFE-DEPTO | titular | 2026-02-15
    %% ASIGNACION: UNID-SOP | eduardo.romero@horizonte-demo.test | JEFE-UNID | titular | 2026-02-15
    %% ASIGNACION: DG-01 | paulina.corona@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: AJ-01 | lucia.torres@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DIR-ADM | manuel.valdes@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: SUB-RH | jessica.olvera@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: DEPTO-NOM | adriana.chavez@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-NOM | sergio.flores@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-CAP | raul.gomez@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-CAP | jorge.robles@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: DEPTO-FIN | beatriz.diaz@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-FIN | oscar.santos@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-SEG | veronica.molina@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-SEG | tania.maldonado@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: UNID-CTRL | enrique.mejia@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: UNID-CTRL | victor.tapia@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: DIR-OPS | fabiola.galindo@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: COORD-DIST | natalia.lozano@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: COORD-DIST | gustavo.pena@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-ALM | karla.rojas@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-ALM | hugo.montoya@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: UNID-CAL | ximena.becerra@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: UNID-CAL | ivan.carrillo@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DIR-TI | mauricio.solis@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: DEPTO-BACK | lorena.sandoval@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-BACK | renata.escobedo@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
    %% ASIGNACION: DEPTO-BACK | miguel.bravo@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-FRONT | andrea.trejo@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: DEPTO-FRONT | cesar.miranda@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: UNID-SOP | brenda.zamora@horizonte-demo.test | ANALISTA-SR | adscrito | 2026-03-01
    %% ASIGNACION: UNID-SOP | rodrigo.palacios@horizonte-demo.test | ANALISTA-JR | adscrito | 2026-03-01
    %% ASIGNACION: UNID-SOP | omar.cisneros@horizonte-demo.test | SIN-CARGO | adscrito | 2026-04-01
```
