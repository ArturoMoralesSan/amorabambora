<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

import EmptyState from '@/components/admin/EmptyState.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { useCan } from '@/composables/useCan';
import { date, money, STATUS_BADGE } from '@/lib/format';

const props = defineProps<{ customer: any; reservations: any[]; sizes: Record<string, string>; statuses: Record<string, string> }>();

const can = useCan();
const editing = ref(false);
const form = useForm({ id: null as number | null, name: '', breed: '', size: 'chico', long_hair: false, notes: '' });

const open = (pet?: any) => {
    form.clearErrors();
    Object.assign(form, pet ? { id: pet.id, name: pet.name, breed: pet.breed ?? '', size: pet.size, long_hair: pet.long_hair, notes: pet.notes ?? '' } : { id: null, name: '', breed: '', size: 'chico', long_hair: false, notes: '' });
    editing.value = true;
};

const save = () => form.post(`/admin/customers/${props.customer.id}/pets`, { preserveScroll: true, onSuccess: () => (editing.value = false) });
</script>

<template>
    <Head :title="customer.name" />
    <div class="admin-page k-stack">
        <PageHeader eyebrow="Cliente" :title="customer.name" :subtitle="[customer.phone, customer.email].filter(Boolean).join(' · ')" :actions="can('customers.edit') ? [{ label: 'Editar datos', href: `/admin/customers/${customer.id}/edit`, variant: 'secondary' }] : []" style="margin-bottom: 0" />
        <p v-if="customer.notes" class="k-notice">{{ customer.notes }}</p>

        <section class="k-card">
            <div class="k-between"><h2 style="margin: 0">Mascotas</h2><button v-if="can('customers.edit') && !editing" type="button" class="admin-btn admin-btn-secondary" @click="open()">Agregar mascota</button></div>

            <form v-if="editing" class="k-stack" style="margin-top: 14px" @submit.prevent="save">
                <div class="k-fields">
                    <label class="k-field"><span>Nombre</span><input v-model="form.name" class="k-input" maxlength="80" required /></label>
                    <label class="k-field"><span>Raza</span><input v-model="form.breed" class="k-input" maxlength="80" /></label>
                    <label class="k-field"><span>Tamaño</span><select v-model="form.size" class="k-input"><option v-for="(l, k) in sizes" :key="k" :value="k">{{ l }}</option></select></label>
                    <label class="k-row"><input v-model="form.long_hair" type="checkbox" class="size-4 accent-[#4e3c57]" /> Pelo largo</label>
                    <label class="k-field wide"><span>Cuidados especiales</span><textarea v-model="form.notes" class="k-input" maxlength="1000" /></label>
                </div>
                <p v-for="e in form.errors" :key="e" class="k-error">{{ e }}</p>
                <div class="k-row">
                    <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing">Guardar</button>
                    <button type="button" class="admin-btn admin-btn-secondary" @click="editing = false">Cancelar</button>
                </div>
            </form>

            <div class="k-scroll">
                <table v-if="customer.pets.length" class="k-table" style="margin-top: 10px">
                    <tbody>
                        <tr v-for="p in customer.pets" :key="p.id">
                            <td><b>{{ p.name }}</b><br /><span class="k-muted">{{ p.breed }}</span></td>
                            <td>{{ sizes[p.size] }}{{ p.long_hair ? ', pelo largo' : '' }}</td>
                            <td>{{ p.notes }}</td>
                            <td class="num"><button v-if="can('customers.edit')" type="button" class="action-btn" @click="open(p)">Editar</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-if="!customer.pets.length && !editing" text="Sin mascotas registradas" />
        </section>

        <section class="k-card k-scroll">
            <h2>Reservaciones</h2>
            <table v-if="reservations.length" class="k-table">
                <tbody>
                    <tr v-for="r in reservations" :key="r.id">
                        <td><Link :href="`/admin/reservations/${r.id}`">{{ r.code }}</Link></td>
                        <td>{{ date(r.starts_on) }}</td>
                        <td><span class="badge" :class="STATUS_BADGE[r.status]">{{ statuses[r.status] }}</span></td>
                        <td class="num">{{ money(r.total) }}</td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-else text="Aún no ha reservado" />
        </section>
    </div>
</template>
