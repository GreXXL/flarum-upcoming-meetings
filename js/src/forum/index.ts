import app from 'flarum/forum/app';
import registerWidget from '../common/registerWidget';

app.initializers.add('grexxl/upcoming-meetings', () => {
  registerWidget(app);
});
