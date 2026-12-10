import { theme as antTheme } from 'ant-design-vue'

// One theme for the whole app (and for pop-ups like messages and notifications).
export const theme = {
  algorithm: antTheme.darkAlgorithm,
  token: {
    colorPrimary:         '#8b5cf6',
    colorInfo:            '#3b82f6',
    colorSuccess:         '#22c55e',
    colorWarning:         '#f59e0b',
    colorError:           '#f43f5e',
    colorBgBase:          '#0b0c1f',
    colorBgContainer:     '#14163a',
    colorBgElevated:      '#1a1c44',
    colorBorder:          'rgba(255,255,255,0.14)',
    colorBorderSecondary: 'rgba(255,255,255,0.08)',
    borderRadius:         10,
    fontFamily:           "'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
  },
  components: {
    Modal:  { contentBg: '#11132e', headerBg: '#11132e' },
    Drawer: { colorBgElevated: '#0f1129' },
  },
}
