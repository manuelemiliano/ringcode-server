@once
<style id="framedev-adaptive-tables-css">
    /* Tablas y DataTables adaptativas (docs/datatables-adaptativas.md) */
    .kt-card:has([data-adaptive-table="true"]) > .kt-card-header {
        height: auto !important;
        min-height: 4.25rem;
        padding-top: 0.875rem !important;
        padding-bottom: 0.875rem !important;
        row-gap: 0.75rem;
        column-gap: 1rem;
    }

    .framedev-toggle-detalle,
    .framedev-movil-subtitulo,
    tr.framedev-fila-detalle {
        display: none;
    }

    @media (max-width: 767.98px) {
        .kt-card:has([data-adaptive-table="true"]) > .kt-card-header {
            padding-top: 1rem !important;
            padding-bottom: 1rem !important;
            row-gap: 0.75rem;
            align-items: stretch;
        }

        .kt-card:has([data-adaptive-table="true"]) > .kt-card-header > div {
            width: 100%;
        }

        .kt-card:has([data-adaptive-table="true"]) > .kt-card-header > div > .flex,
        .kt-card:has([data-adaptive-table="true"]) > .kt-card-header .kt-input {
            width: 100%;
        }

        [data-adaptive-table="true"] .kt-scrollable-x-auto {
            overflow-x: visible;
        }

        [data-adaptive-table="true"] table {
            width: 100% !important;
            table-layout: auto !important;
        }

        [data-adaptive-table="true"] th[data-adaptive-mobile="subtitulo"],
        [data-adaptive-table="true"] th[data-adaptive-mobile="detalle"],
        [data-adaptive-table="true"] td.framedev-col-subtitulo,
        [data-adaptive-table="true"] td.framedev-col-detalle {
            display: none !important;
        }

        [data-adaptive-table="true"] th[data-adaptive-mobile="principal"],
        [data-adaptive-table="true"] td.framedev-col-principal {
            min-width: 0 !important;
            max-width: none !important;
            width: auto !important;
            padding-top: 0.75rem;
            padding-bottom: 0.75rem;
        }

        [data-adaptive-table="true"] th[data-adaptive-mobile="acciones"],
        [data-adaptive-table="true"] td.framedev-col-acciones {
            min-width: 0 !important;
            max-width: none !important;
            width: 1% !important;
            white-space: nowrap;
            text-align: right;
            vertical-align: middle;
        }

        [data-adaptive-table="true"] td.framedev-col-acciones > * {
            justify-content: flex-end;
        }

        [data-adaptive-table="true"] .framedev-celda-principal-wrap {
            display: flex;
            align-items: flex-start;
            gap: 0.625rem;
            min-width: 0;
        }

        [data-adaptive-table="true"] .framedev-celda-principal-body {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            min-width: 0;
            flex: 1;
            word-break: break-word;
        }

        [data-adaptive-table="true"] .framedev-toggle-detalle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.625rem;
            height: 1.625rem;
            margin-top: 0.125rem;
            flex-shrink: 0;
            border-radius: 9999px;
            border: 1px solid var(--border, #d1d5db);
            background-color: var(--background, #ffffff);
            color: var(--foreground, #111827);
            font-size: 0.95rem;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }

        [data-adaptive-table="true"] tr.framedev-fila-abierta .framedev-toggle-detalle {
            background-color: var(--primary, #1b84ff);
            border-color: var(--primary, #1b84ff);
            color: #ffffff;
        }

        [data-adaptive-table="true"] .framedev-movil-subtitulo {
            display: block;
            font-size: 0.75rem;
            line-height: 1.35;
            color: var(--secondary-foreground, #6b7280);
            word-break: break-word;
        }

        [data-adaptive-table="true"] tr.framedev-fila-detalle:not([hidden]) {
            display: table-row;
        }

        [data-adaptive-table="true"] tr.framedev-fila-detalle > td {
            padding: 0.5rem 0.875rem 0.75rem 1rem !important;
            background-color: var(--accent, rgba(148, 163, 184, 0.08));
            border-left: 3px solid var(--primary, #1b84ff);
        }

        [data-adaptive-table="true"] .framedev-detalle-lista {
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
        }

        [data-adaptive-table="true"] .framedev-detalle-item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.375rem 0;
            border-bottom: 1px solid var(--border, rgba(148, 163, 184, 0.25));
        }

        [data-adaptive-table="true"] .framedev-detalle-item:last-child {
            border-bottom: 0;
            padding-bottom: 0;
        }

        [data-adaptive-table="true"] .framedev-detalle-item dt {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--secondary-foreground, #6b7280);
            flex-shrink: 0;
            margin: 0;
        }

        [data-adaptive-table="true"] .framedev-detalle-item dd {
            font-size: 0.75rem;
            color: var(--foreground, #111827);
            text-align: right;
            min-width: 0;
            word-break: break-word;
            margin: 0;
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            align-items: center;
            gap: 0.25rem;
        }
    }
</style>
@endonce
