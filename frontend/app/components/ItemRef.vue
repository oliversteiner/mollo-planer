<script setup lang="ts">
/**
 * The reference of a task, todo or milestone («k-1460», «t-57», «m-14»), shown as a small grey pill (Auftrag 127 C,
 * design of Laura in Auftrag 99, variant B). It is real text in the normal DOM, not a wa-badge: marking text inside a
 * shadow DOM is unreliable in Safari. One click or double-click marks the whole reference (user-select: all); the
 * element stops click and double-click, so the card, the row or the drawer around it does not open. No copy button
 * (decision Oliver). It is no control and takes no focus.
 *
 * For a screen reader the visible text is hidden and a plain label follows, «Reference k-1460»: «k-1460» alone is read
 * as «k minus 1460». The label sits after the title in the DOM, where the component stands after it.
 */
const props = defineProps<{
  kind: 'task' | 'todo' | 'milestone'
  /** The number from GraphQL, without the prefix */
  id: string | number
}>()

const { t } = useI18n()

const PREFIX = { task: 'k', todo: 't', milestone: 'm' } as const
const text = computed(() => `${PREFIX[props.kind]}-${props.id}`)
</script>

<template>
  <span
    class="item-ref"
    @click.stop
    @dblclick.stop
  >
    <span
      class="item-ref-text"
      aria-hidden="true"
    >{{ text }}</span>
    <span class="wa-visually-hidden">{{ t('item.reference', { ref: text }) }}</span>
  </span>
</template>

<style scoped>
.item-ref {
  display: inline-flex;
  flex: none;
  white-space: nowrap;
}

.item-ref-text {
  padding: 0 var(--wa-space-xs);
  border-radius: var(--wa-border-radius-pill);
  background-color: var(--wa-color-neutral-fill-normal);
  color: var(--wa-color-text-normal);
  font-family: var(--wa-font-family-code);
  font-size: var(--wa-font-size-xs);
  font-weight: var(--wa-font-weight-normal);
  line-height: 1.5;
  cursor: text;
  -webkit-user-select: all;
  user-select: all;
}
</style>
