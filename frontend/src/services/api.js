import axios from 'axios'

const http = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api',
})

// Graph & topics
export const getGraph           = ()            => http.get('/graph').then(r => r.data)
export const getRelationTypes   = ()            => http.get('/relation-types').then(r => r.data)
export const getTopic           = (id)          => http.get(`/topics/${encodeURIComponent(id)}`).then(r => r.data)
export const addTopic           = (data)        => http.post('/topics', data).then(r => r.data)
export const updateTopic        = (id, data)    => http.patch(`/topics/${encodeURIComponent(id)}`, data).then(r => r.data)
export const deleteTopic        = (id)          => http.delete(`/topics/${encodeURIComponent(id)}`)
export const getLearningPath    = (id)          => http.get(`/topics/${encodeURIComponent(id)}/learning-path`).then(r => r.data)
export const getRecommendations = (id)          => http.get(`/topics/${encodeURIComponent(id)}/recommendations`).then(r => r.data)

// Relations
export const connectTopics    = (from, to, type) => http.post('/relations', { from, to, type }).then(r => r.data)
export const disconnectTopics = (from, to, type) => http.delete('/relations', { params: { from, to, type } })

// Notes → graph: the AI drafts topics + connections, the user reviews, then imports.
export const notesToGraph = (notes)                 => http.post('/ai/notes-to-graph', { notes }).then(r => r.data)
export const importGraph  = ({ topics, relations }) => http.post('/graph/import', { topics, relations }).then(r => r.data)

// AI
export const aiSuggestion = (topic) => http.get('/ai/suggestion', { params: { topic } }).then(r => r.data.suggestion)
export const aiRelated    = (topic) => http.get('/ai/related', { params: { topic } }).then(r => r.data)
export const chatWithGraph = ({ messages, selectedTopic }) =>
  http.post('/ai/chat', { messages, ...(selectedTopic ? { selectedTopic } : {}) })
    .then(({ data }) => {
      if (data?.reply != null) return String(data.reply)
      throw new Error('Chat response missing reply')
    })

/** Turn an axios error into a readable message. */
export const errorMessage = (err, fallback = 'Something went wrong') =>
  err?.response?.data?.error
  ?? (err?.request && !err?.response ? 'Cannot reach the backend. Is it running on port 8000?' : null)
  ?? err?.message
  ?? fallback
