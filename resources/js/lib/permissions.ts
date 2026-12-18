const MODULES: Record<string, string> = {
    about: 'Acerca de', banners: 'Banners', coupons: 'Cupones', customers: 'Clientes y mascotas', dashboard: 'Panel', inventory: 'Inventario',
    offers: 'Ofertas y descuentos', payments: 'Pagos', permissions: 'Permisos', pos: 'Punto de venta', products: 'Productos',
    reservations: 'Reservaciones', roles: 'Roles', sales: 'Ventas', services: 'Servicios', settings: 'Configuración', users: 'Usuarios',
};
const ACTIONS: Record<string, string> = { view: 'Ver', create: 'Crear', edit: 'Editar', delete: 'Eliminar', cancel: 'Cancelar', refund: 'Devolver dinero', sell: 'Cobrar' };

export const moduleLabel = (module: string): string => MODULES[module] ?? module;
export const actionLabel = (permission: string): string => ACTIONS[permission.split('.')[1]] ?? permission;
