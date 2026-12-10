import { createApp } from 'vue'
import Antd, { ConfigProvider } from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import './styles.css'
import App from './App.vue'
import { theme } from './theme'

// Static pop-ups (message, notification) are rendered outside <a-config-provider>, so theme them too.
ConfigProvider.config({ theme })

createApp(App).use(Antd).mount('#app')
