import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import Rule from '../common/models/Rule';
import RulesPage from './components/RulesPage';

/* The rules page and the bypass permission. */
export default [
  new Extend.Store().add('pacer-rules', Rule),
  new Extend.Admin().page(RulesPage).permission(
    () => ({
      permission: 'ernestdefoe-pacer.bypass',
      icon: 'fas fa-hourglass-half',
      label: app.translator.trans('ernestdefoe-pacer.admin.permissions.bypass'),
    }),
    'start',
    90
  ),
];
