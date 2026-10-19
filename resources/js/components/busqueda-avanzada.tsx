import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Plus, SlidersHorizontal, X } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';

// --- Catálogo de campos y operadores (debe coincidir con ClienteService) ---

type TipoCampo = 'texto' | 'id' | 'relacion' | 'fecha' | 'numero';

export interface Condicion {
    campo: string;
    operador: string;
    valor: string;
}

interface Opcion {
    value: string;
    label: string;
}

const CAMPOS: { value: string; label: string; tipo: TipoCampo }[] = [
    { value: 'codigo', label: '# Cliente (código)', tipo: 'texto' },
    { value: 'barrio', label: 'Barrio', tipo: 'id' },
    { value: 'estado', label: 'Estado', tipo: 'relacion' },
    { value: 'tipo_plan', label: 'Tipo de plan', tipo: 'relacion' },
    { value: 'identificacion', label: 'Identificación', tipo: 'texto' },
    { value: 'nombre', label: 'Primer nombre', tipo: 'texto' },
    { value: 'apellido', label: 'Primer apellido', tipo: 'texto' },
    { value: 'telefono_1', label: 'Teléfono 1', tipo: 'texto' },
    { value: 'telefono_2', label: 'Teléfono 2', tipo: 'texto' },
    { value: 'direccion', label: 'Dirección', tipo: 'texto' },
    { value: 'fecha_instalacion', label: 'Fecha de instalación', tipo: 'fecha' },
    { value: 'dia_corte', label: 'Día de corte', tipo: 'numero' },
];

const OPERADORES: Record<TipoCampo, Opcion[]> = {
    texto: [
        { value: 'contiene', label: 'contiene' },
        { value: 'igual', label: 'es igual a' },
        { value: 'empieza', label: 'empieza por' },
        { value: 'termina', label: 'termina en' },
        { value: 'distinto', label: 'no contiene' },
    ],
    id: [
        { value: 'igual', label: 'es' },
        { value: 'distinto', label: 'no es' },
    ],
    relacion: [
        { value: 'igual', label: 'es' },
        { value: 'distinto', label: 'no es' },
    ],
    fecha: [
        { value: 'igual', label: 'es el' },
        { value: 'desde', label: 'desde' },
        { value: 'hasta', label: 'hasta' },
        { value: 'distinto', label: 'no es el' },
    ],
    numero: [
        { value: 'igual', label: 'es' },
        { value: 'desde', label: 'mayor o igual a' },
        { value: 'hasta', label: 'menor o igual a' },
        { value: 'distinto', label: 'no es' },
    ],
};

const tipoDe = (campo: string): TipoCampo => CAMPOS.find((c) => c.value === campo)?.tipo ?? 'texto';
const nueva = (): Condicion => ({ campo: 'codigo', operador: 'contiene', valor: '' });

/** Lee el JSON del filtro 'avanzado' (tolerante a basura). */
export function leerCondiciones(json?: string): Condicion[] {
    try {
        const lista = json ? JSON.parse(json) : [];
        return Array.isArray(lista)
            ? lista.filter((c) => c && typeof c.campo === 'string' && typeof c.valor === 'string')
            : [];
    } catch {
        return [];
    }
}

interface Catalogos {
    barrios: { id: number; nombre: string; ciudad_id: number }[];
    ciudades: { id: number; nombre: string }[];
    estados: string[];
    tiposPlan: { id: number; nombre: string }[];
}

/** Texto legible de una condición, para las etiquetas de filtros activos. */
export function describirCondicion(c: Condicion, cat: Catalogos): string {
    const campo = CAMPOS.find((x) => x.value === c.campo)?.label ?? c.campo;
    const operador = OPERADORES[tipoDe(c.campo)].find((o) => o.value === c.operador)?.label ?? c.operador;
    let valor = c.valor;
    if (c.campo === 'barrio') valor = cat.barrios.find((b) => String(b.id) === c.valor)?.nombre ?? c.valor;
    if (c.campo === 'tipo_plan') valor = cat.tiposPlan.find((t) => String(t.id) === c.valor)?.nombre ?? c.valor;
    return `${campo} ${operador} ${valor}`;
}

interface Props extends Catalogos {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    condiciones: Condicion[];
    onAplicar: (condiciones: Condicion[]) => void;
}

/**
 * Búsqueda avanzada de clientes: una o varias condiciones "campo + operador +
 * valor" que deben cumplirse todas. Se combina con los demás filtros.
 */
export function BusquedaAvanzada({ open, onOpenChange, condiciones, onAplicar, barrios, ciudades, estados, tiposPlan }: Props) {
    const [filas, setFilas] = useState<Condicion[]>([]);

    // Al abrir, se parte de las condiciones activas (o de una fila vacía).
    useEffect(() => {
        if (open) setFilas(condiciones.length ? condiciones : [nueva()]);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const cambiar = (i: number, cambios: Partial<Condicion>) =>
        setFilas((prev) => prev.map((f, j) => (j === i ? { ...f, ...cambios } : f)));

    const cambiarCampo = (i: number, campo: string) =>
        cambiar(i, { campo, operador: OPERADORES[tipoDe(campo)][0].value, valor: '' });

    const aplicar = (e: FormEvent) => {
        e.preventDefault();
        onAplicar(filas.filter((f) => f.valor.trim() !== '').map((f) => ({ ...f, valor: f.valor.trim() })));
        onOpenChange(false);
    };

    const nombreCiudad = (id: number) => ciudades.find((c) => c.id === id)?.nombre;

    const campoValor = (f: Condicion, i: number) => {
        const tipo = tipoDe(f.campo);
        const comun = { id: `valor-${i}`, 'aria-label': 'Valor' };

        if (f.campo === 'barrio' || f.campo === 'estado' || f.campo === 'tipo_plan') {
            const opciones: Opcion[] =
                f.campo === 'barrio'
                    ? barrios.map((b) => ({ value: String(b.id), label: `${b.nombre}${nombreCiudad(b.ciudad_id) ? ` — ${nombreCiudad(b.ciudad_id)}` : ''}` }))
                    : f.campo === 'estado'
                      ? estados.map((e) => ({ value: e, label: e }))
                      : tiposPlan.map((t) => ({ value: String(t.id), label: t.nombre }));
            return (
                <Select value={f.valor} onValueChange={(v) => cambiar(i, { valor: v })}>
                    <SelectTrigger {...comun} className="w-full"><SelectValue placeholder="Selecciona" /></SelectTrigger>
                    <SelectContent className="max-h-72">
                        {opciones.map((o) => (
                            <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            );
        }

        return (
            <Input
                {...comun}
                type={tipo === 'fecha' ? 'date' : tipo === 'numero' ? 'number' : 'text'}
                min={tipo === 'numero' ? 1 : undefined}
                max={tipo === 'numero' ? 31 : undefined}
                value={f.valor}
                onChange={(e) => cambiar(i, { valor: e.target.value })}
                placeholder={tipo === 'texto' ? 'Escribe el valor' : undefined}
                className="w-full"
            />
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] w-[calc(100vw-1rem)] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <SlidersHorizontal className="size-4" /> Búsqueda avanzada
                    </DialogTitle>
                    <DialogDescription>Se muestran los clientes que cumplen todas las condiciones.</DialogDescription>
                </DialogHeader>

                <form onSubmit={aplicar} className="space-y-4">
                    <div className="space-y-3">
                        {filas.map((f, i) => (
                            <div key={i} className="grid grid-cols-1 gap-2 rounded-lg border p-3 sm:grid-cols-[1.2fr_1fr_1.4fr_auto] sm:items-center sm:border-0 sm:p-0">
                                <Select value={f.campo} onValueChange={(v) => cambiarCampo(i, v)}>
                                    <SelectTrigger className="w-full" aria-label="Campo"><SelectValue /></SelectTrigger>
                                    <SelectContent className="max-h-72">
                                        {CAMPOS.map((c) => (
                                            <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select value={f.operador} onValueChange={(v) => cambiar(i, { operador: v })}>
                                    <SelectTrigger className="w-full" aria-label="Operador"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        {OPERADORES[tipoDe(f.campo)].map((o) => (
                                            <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {campoValor(f, i)}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="justify-self-end"
                                    title="Quitar condición"
                                    onClick={() => setFilas((prev) => (prev.length > 1 ? prev.filter((_, j) => j !== i) : [nueva()]))}
                                >
                                    <X className="size-4" />
                                    <span className="sm:hidden">Quitar</span>
                                </Button>
                            </div>
                        ))}
                    </div>

                    {filas.length < 10 && (
                        <Button type="button" variant="outline" size="sm" onClick={() => setFilas((prev) => [...prev, nueva()])}>
                            <Plus className="size-4" /> Agregar condición
                        </Button>
                    )}

                    <DialogFooter className="flex-col-reverse gap-2 sm:flex-row">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                onAplicar([]);
                                onOpenChange(false);
                            }}
                        >
                            Quitar búsqueda avanzada
                        </Button>
                        <Button type="submit">Buscar</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
